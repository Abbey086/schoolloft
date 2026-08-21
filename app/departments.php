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

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function require_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], (string) $sent)) {
        json_out(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh the page.'], 419);
    }
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../school_login.php');
    exit;
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {
    if ($action === "data") {
        $departments = $pdo->prepare("SELECT 
            d.*, 
            u.full_name AS hod_full_name, 
            u.id AS hod_user_id,
            (
                SELECT COUNT(*) 
                FROM employees e 
                WHERE e.department_id = d.id
            ) AS total_employees,
            (
                SELECT COUNT(*) 
                FROM roles r 
                WHERE r.department_id = d.id
            ) AS total_roles
        FROM departments d
        LEFT JOIN employees u ON d.hod = u.id
        WHERE d.user_id = ?
        ORDER BY d.name ASC;");
        $departments->execute([$userId]);
        $departments = $departments->fetchAll(PDO::FETCH_ASSOC);

        $roles = $pdo->prepare("SELECT roles.*, departments.name, (SELECT COUNT(*) FROM employees WHERE employees.role_id = roles.id) AS staff_count FROM roles LEFT JOIN departments ON roles.department_id = departments.id WHERE roles.user_id = ? ORDER BY roles.title ASC");
        $roles->execute([$userId]);
        $roles = $roles->fetchAll(PDO::FETCH_ASSOC);

        $employees = $pdo->prepare("SELECT id, full_name FROM employees WHERE user_id = ? ORDER BY full_name ASC");
        $employees->execute([$userId]);
        $employees = $employees->fetchAll(PDO::FETCH_ASSOC);

        $count = $pdo->prepare("SELECT COUNT(*) FROM departments WHERE user_id = ? AND hod != 0");
        $count->execute([$userId]);
        $n = ((int) $count->fetchColumn());

        json_out([
            'ok' => true, 
            'departments' => $departments,
            'roles' => $roles,
            'employees' => $employees,
            'stats' => [
                'departments' => count($departments),
                'titles' => count($roles),
                'hods' => $n
            ],
        ]);
    }

    if ($action === 'department_dossier') {
        $deptId = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT d.*, u.full_name AS hod_full_name, u.email AS hod_email FROM departments d LEFT JOIN employees u ON d.hod = u.id WHERE d.id = ? AND d.user_id = ?");
        $stmt->execute([$deptId, $userId]);
        $dept = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$dept) {
            json_out(['ok' => false, 'error' => 'Department not found.'], 404);
        }

        // Roles in this dept
        $rolesStmt = $pdo->prepare("SELECT r.*, (SELECT COUNT(*) FROM employees WHERE role_id = r.id) as staff_count FROM roles r WHERE r.department_id = ? AND r.user_id = ? ORDER BY r.title ASC");
        $rolesStmt->execute([$deptId, $userId]);
        $rolesList = $rolesStmt->fetchAll(PDO::FETCH_ASSOC);

        // Employees in this dept
        $empStmt = $pdo->prepare("SELECT e.id, e.full_name, e.email, r.title as role_title FROM employees e LEFT JOIN roles r ON e.role_id = r.id WHERE e.department_id = ? AND e.user_id = ? ORDER BY e.full_name ASC");
        $empStmt->execute([$deptId, $userId]);
        $empList = $empStmt->fetchAll(PDO::FETCH_ASSOC);

        json_out([
            'ok' => true,
            'department' => $dept,
            'roles' => $rolesList,
            'employees' => $empList
        ]);
    }

    if ($action === 'add_department' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $name = str_field($_POST, 'name');
        $hod = (int) ($_POST['hod'] ?? 0);
        $description = str_field($_POST, 'description');
        $code = strtoupper(str_field($_POST, 'code'));
        $isTeaching = isset($_POST['is_teaching']) ? 1 : 0;

        if ($name === '' || $code === '') {
            json_out(['ok' => false, 'error' => 'Department name and code are required.'], 422);
        }
        try {
            $stmt = $pdo->prepare("INSERT INTO departments (user_id, name, code, is_teaching, description, hod) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$userId, $name, $code, $isTeaching, $description, $hod]);
            json_out(['ok' => true]);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000' ? 'That department code already exists.' : 'Could not save department.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    if ($action === 'edit_department' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);
        $name = str_field($_POST, 'name');
        $hod = (int) ($_POST['hod'] ?? 0);
        $description = str_field($_POST, 'description');
        $code = strtoupper(str_field($_POST, 'code'));
        $isTeaching = isset($_POST['is_teaching']) ? 1 : 0;

        if ($id <= 0 || $name === '' || $code === '') {
            json_out(['ok' => false, 'error' => 'Department name and code are required.'], 422);
        }
        try {
            $stmt = $pdo->prepare("UPDATE departments SET name = ?, code = ?, is_teaching = ?, description = ?, hod = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$name, $code, $isTeaching, $description, $hod, $id, $userId]);
            json_out(['ok' => true]);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000' ? 'That department code already exists.' : 'Could not update department.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    if ($action === 'add_role' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $departmentId = (int) ($_POST['dept_id'] ?? 0);
        $title = str_field($_POST, 'role_title');
        $access = str_field($_POST, 'access_level');

        if ($departmentId <= 0 || $title === '') {
            json_out(['ok' => false, 'error' => 'Department and role title are required.'], 422);
        }
        $check = $pdo->prepare("SELECT id FROM departments WHERE id = ? AND user_id = ?");
        $check->execute([$departmentId, $userId]);
        if (!$check->fetchColumn()) json_out(['ok' => false, 'error' => 'Invalid department.'], 422);

        $stmt = $pdo->prepare("INSERT INTO roles (user_id, department_id, title, access) VALUES (?,?,?, ?)");
        $stmt->execute([$userId, $departmentId, $title, $access]);
        json_out(['ok' => true]);
    }

    if ($action === 'edit_role' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);
        $departmentId = (int) ($_POST['dept_id'] ?? 0);
        $title = str_field($_POST, 'role_title');
        $access = str_field($_POST, 'access_level');

        if ($id <= 0 || $departmentId <= 0 || $title === '') {
            json_out(['ok' => false, 'error' => 'Department and role title are required.'], 422);
        }
        $check = $pdo->prepare("SELECT id FROM departments WHERE id = ? AND user_id = ?");
        $check->execute([$departmentId, $userId]);
        if (!$check->fetchColumn()) json_out(['ok' => false, 'error' => 'Invalid department.'], 422);

        $stmt = $pdo->prepare("UPDATE roles SET department_id = ?, title = ?, access = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([$departmentId, $title, $access, $id, $userId]);
        json_out(['ok' => true]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Departments & Roles</title>
 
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
    .badge-permission {
      background-color: #f3f4f6;
      color: #374151;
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
  </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>
    
    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        
        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Departments</span> & Roles
                </h2>
                <p class="text-sm text-gray-500 mt-1">Structure organizational units, assign Heads of Departments (HoDs), and configure job titles</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="openModal('add-role-modal')" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-shield-user-line text-base text-primary"></i> Create Role Title
                </button>
                <button onclick="openModal('add-dept-modal')" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Add Department
                </button>
            </div>
        </div>

        <!-- Navigation Tabs for Employee Management -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="employees.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Employees Directory</a>
            <a href="payroll.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payroll Management</a>
            <a href="leave_attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Leave & Attendance</a>
            <a href="departments.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Departments & Roles</a>
            <a href="appraisals.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Performance & Appraisals</a>
            <a href="document_center.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Document Center</a>
        </nav>

        <!-- Department Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <div class="text-xs text-gray-500 font-bold uppercase mb-1">Active Departments</div>
                <div class="text-2xl font-black text-gray-800"><span id="dept_count">0</span> Units</div>
            </div>
            <div class="stat-card bg-teal-50 p-4 rounded-lg border border-teal-200 shadow-sm">
                <div class="text-xs text-teal-800 font-bold uppercase mb-1">Configured Job Titles</div>
                <div class="text-2xl font-black text-teal-800"><span id="title_count">0</span> Roles</div>
            </div>
            <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
                <div class="text-xs text-blue-700 font-bold uppercase mb-1">Department Heads</div>
                <div class="text-2xl font-black text-blue-700"><span id="hod_count">0</span> Assigned</div>
            </div>
        </div>

        <!-- Section Title: Departments -->
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-700 flex items-center gap-2">
                <i class="ri-building-4-line text-primary"></i> School Departments
            </h3>
        </div>

        <!-- Departments Cards Grid -->
        <div id="departments-grid" class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10 animate-fade-in-up delay-100">
        </div>

        <!-- Section Title: Job Roles & System Permissions -->
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-700 flex items-center gap-2">
                <i class="ri-shield-user-line text-primary"></i> Job Titles & Access Roles
            </h3>
        </div>

        <!-- Roles Table -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up delay-200">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-64">Role Title</th>
                            <th class="py-3 px-4">Assigned Department</th>
                            <th class="py-3 px-4 text-center">Staff Count</th>
                            <th class="py-3 px-4">System Access Privilege</th>
                            <th class="py-3 px-4 w-28 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700" id="roles-tbody">
                    </tbody>
                </table>
            </div>
        </div>

    </main>

    <!-- Modal: Add Department -->
    <div id="add-dept-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-building-4-line"></i> Create New Department</h3>
                <button onclick="closeModal('add-dept-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            
            <form id="process_department" method="POST" class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Department Code *</label>
                        <input type="text" name="code" placeholder="e.g. DEPT-SPORTS" required class="form-input font-mono uppercase">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Department Name *</label>
                        <input type="text" name="name" placeholder="e.g. Physical Education & Athletics" required class="form-input">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Assign Head of Department (HoD)</label>
                        <select name="hod" class="form-input stf-dropdown"></select>
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Department Description</label>
                        <textarea name="description" rows="3" placeholder="Brief outline of the department's responsibilities..." class="form-input resize-none"></textarea>
                    </div>

                    <label class="flex items-center gap-2 text-xs font-medium text-gray-600 cursor-pointer">
                        <input type="checkbox" name="is_teaching" checked class="rounded text-primary focus:ring-primary h-4 w-4"> This is a teaching department
                    </label>
                    <p class="text-red-500 text-xs hidden md:col-span-2" id='dept-error'></p>
                </div>

                <div class="flex justify-end gap-3 pt-6 mt-2 border-t border-gray-100">
                    <button type="button" onclick="closeModal('add-dept-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Department</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Department -->
    <div id="edit-dept-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-edit-line"></i> Edit Department</h3>
                <button onclick="closeModal('edit-dept-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            
            <form id="process_edit_department" method="POST" class="p-6">
                <input type="hidden" name="id" id="edit_dept_id">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Department Code *</label>
                        <input type="text" name="code" id="edit_dept_code" required class="form-input font-mono uppercase">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Department Name *</label>
                        <input type="text" name="name" id="edit_dept_name" required class="form-input">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Assign Head of Department (HoD)</label>
                        <select name="hod" id="edit_dept_hod" class="form-input stf-dropdown"></select>
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Department Description</label>
                        <textarea name="description" id="edit_dept_description" rows="3" class="form-input resize-none"></textarea>
                    </div>

                    <label class="flex items-center gap-2 text-xs font-medium text-gray-600 cursor-pointer">
                        <input type="checkbox" name="is_teaching" id="edit_dept_is_teaching" class="rounded text-primary focus:ring-primary h-4 w-4"> This is a teaching department
                    </label>
                    <p class="text-red-500 text-xs hidden md:col-span-2" id='edit-dept-error'></p>
                </div>

                <div class="flex justify-end gap-3 pt-6 mt-2 border-t border-gray-100">
                    <button type="button" onclick="closeModal('edit-dept-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Update Department</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Add Role -->
    <div id="add-role-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-shield-user-line"></i> Create Job Role / Title</h3>
                <button onclick="closeModal('add-role-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            
            <form id="process_role" method="POST" class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group md:col-span-2">
                        <label class="form-label">Role Title *</label>
                        <input type="text" name="role_title" placeholder="e.g. Senior Laboratory Technician" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Department *</label>
                        <select name="dept_id" class="form-input dpt-dropdown" required></select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">System Access Level *</label>
                        <select name="access_level" required class="form-input">
                            <option value="STANDARD">Standard Teacher Access</option>
                            <option value="FINANCE">Finance & Payroll Manager</option>
                            <option value="ADMIN">Super Admin</option>
                            <option value="NONE">No System Login</option>
                        </select>
                    </div>
                </div>

                <p class="text-red-500 text-xs hidden col-span-2" id='role-error'></p>

                <div class="flex justify-end gap-3 pt-6 mt-2 border-t border-gray-100">
                    <button type="button" onclick="closeModal('add-role-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Job Role</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Role -->
    <div id="edit-role-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-edit-line"></i> Edit Job Role / Title</h3>
                <button onclick="closeModal('edit-role-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            
            <form id="process_edit_role" method="POST" class="p-6">
                <input type="hidden" name="id" id="edit_role_id">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group md:col-span-2">
                        <label class="form-label">Role Title *</label>
                        <input type="text" name="role_title" id="edit_role_title" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Department *</label>
                        <select name="dept_id" id="edit_role_dept_id" class="form-input dpt-dropdown" required></select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">System Access Level *</label>
                        <select name="access_level" id="edit_role_access_level" required class="form-input">
                            <option value="STANDARD">Standard Teacher Access</option>
                            <option value="FINANCE">Finance & Payroll Manager</option>
                            <option value="ADMIN">Super Admin</option>
                            <option value="NONE">No System Login</option>
                        </select>
                    </div>
                </div>

                <p class="text-red-500 text-xs hidden col-span-2" id='edit-role-error'></p>

                <div class="flex justify-end gap-3 pt-6 mt-2 border-t border-gray-100">
                    <button type="button" onclick="closeModal('edit-role-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Update Job Role</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Department Dossier -->
    <div id="dept-dossier-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up">
            <!-- Dossier Header -->
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-white/20 flex items-center justify-center font-bold text-lg">
                        <i class="ri-folder-user-line"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-xl leading-tight" id="dossier-title">Department Dossier</h3>
                        <p class="text-xs text-teal-100" id="dossier-code">DEPT CODE</p>
                    </div>
                </div>
                <button onclick="closeModal('dept-dossier-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-2xl"></i>
                </button>
            </div>

            <!-- Dossier Content Body -->
            <div class="p-6 overflow-y-auto space-y-6 text-sm">
                <!-- Overview Cards -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        <span class="text-xs text-gray-500 font-bold uppercase block mb-1">Head of Department</span>
                        <div class="font-bold text-gray-900 text-base flex items-center gap-2" id="dossier-hod-name">
                            No HoD Assigned
                        </div>
                        <span class="text-xs text-gray-500 block mt-0.5" id="dossier-hod-email">-</span>
                    </div>

                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        <span class="text-xs text-gray-500 font-bold uppercase block mb-1">Classification</span>
                        <div class="font-bold text-gray-900 text-base" id="dossier-type">
                            Standard
                        </div>
                        <span class="text-xs text-gray-500 block mt-0.5">Academic / Operations</span>
                    </div>

                    <div class="bg-teal-50 border border-teal-200 rounded-lg p-4">
                        <span class="text-xs text-teal-700 font-bold uppercase block mb-1">Total Unit Staff</span>
                        <div class="font-black text-teal-900 text-xl" id="dossier-staff-count">
                            0 Employees
                        </div>
                        <span class="text-xs text-teal-600 block mt-0.5" id="dossier-roles-count">0 Roles Configured</span>
                    </div>
                </div>

                <!-- Department Description -->
                <div class="border border-gray-200 rounded-lg p-4 bg-white">
                    <h4 class="font-bold text-xs uppercase text-gray-500 mb-1">Department Description & Scope</h4>
                    <p class="text-gray-700 text-sm leading-relaxed" id="dossier-description">No description provided.</p>
                </div>

                <!-- Configured Roles Section -->
                <div>
                    <h4 class="font-bold text-gray-800 text-base mb-3 flex items-center gap-2">
                        <i class="ri-shield-user-line text-primary"></i> Configured Job Roles
                    </h4>
                    <div class="border border-gray-200 rounded-lg overflow-hidden">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="bg-gray-100 text-gray-600 font-semibold uppercase">
                                <tr>
                                    <th class="py-2.5 px-4">Role Title</th>
                                    <th class="py-2.5 px-4">Access Level</th>
                                    <th class="py-2.5 px-4 text-center">Assigned Personnel</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 text-gray-700" id="dossier-roles-tbody">
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Assigned Personnel Directory -->
                <div>
                    <h4 class="font-bold text-gray-800 text-base mb-3 flex items-center gap-2">
                        <i class="ri-group-line text-primary"></i> Department Personnel
                    </h4>
                    <div class="border border-gray-200 rounded-lg overflow-hidden">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="bg-gray-100 text-gray-600 font-semibold uppercase">
                                <tr>
                                    <th class="py-2.5 px-4">Staff Name</th>
                                    <th class="py-2.5 px-4">Job Role Title</th>
                                    <th class="py-2.5 px-4">Email Contact</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 text-gray-700" id="dossier-staff-tbody">
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200 flex justify-end">
                <button onclick="closeModal('dept-dossier-modal')" class="px-5 py-2 bg-gray-200 text-gray-700 rounded text-sm font-bold hover:bg-gray-300 transition-colors">Close Dossier</button>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
        let globalDepartments = [];
        let globalRoles = [];

        function openModal(id) {
            document.getElementById(id).classList.remove('hidden');
        }

        function closeModal(id) {
            document.getElementById(id).classList.add('hidden');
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

        async function loadData() {
            const response = await api('data');
            if (!response.ok) { 
                console.error(response.error || 'Could not load data.'); 
                return; 
            }

            globalDepartments = response.departments || [];
            globalRoles = response.roles || [];

            populateDropdowns(response);
            renderDepartments(globalDepartments);
            renderRoles(globalRoles);
        }
        loadData();

        function populateDropdowns(data) {
            var emps = data.employees || [];
            var depts = data.departments || [];

            var dhtml = '<option value="">Select Department...</option>' + depts.map(d => `<option value="${d.id}">${d.name}</option>`).join("");
            var shtml = '<option value="">Select Staff Member...</option>' + emps.map(e => `<option value="${e.id}">${e.full_name}</option>`).join("");

            document.querySelectorAll('.stf-dropdown').forEach(el => el.innerHTML = shtml);
            document.querySelectorAll('.dpt-dropdown').forEach(el => el.innerHTML = dhtml);

            document.getElementById('dept_count').textContent = data.stats.departments || 0;
            document.getElementById('hod_count').textContent = data.stats.hods || 0;
            document.getElementById('title_count').textContent = data.stats.titles || 0;
        }

        function renderDepartments(departments) {
            var html = '';
            departments.forEach(function(dept) {
                html += `
                    <div class="bg-white rounded-lg border border-gray-200 shadow-sm p-5 hover:border-primary transition-colors flex flex-col justify-between">
                        <div>
                            <div class="flex flex-col py-3">
                                <div class="flex justify-between items-center">
                                    <span class="text-[10px] font-mono bg-gray-100 text-gray-600 px-2 py-0.5 rounded uppercase font-bold">${dept.code}</span>
                                    <span class="badge badge-active"><i class="ri-team-line"></i> ${dept.total_employees} Staff</span>
                                </div>
                                <h4 class="text-lg font-bold text-gray-800 mt-1">${dept.name}</h4>
                            </div>
                            <p class="text-xs text-gray-500 mb-4 line-clamp-2">${dept.description || 'No description provided.'}</p>
                            <div class="bg-gray-50 p-3 rounded border border-gray-100 mb-4 flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center font-bold text-xs">
                                    ${dept.hod_full_name ? dept.hod_full_name.charAt(0) : '?'}
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-gray-800">${dept.hod_full_name || 'No HOD assigned'}</div>
                                    <div class="text-[10px] text-gray-500">Head of Department (HoD)</div>
                                </div>
                            </div>
                        </div>
                        <div class="pt-3 border-t border-gray-100 flex items-center justify-between text-xs text-gray-500">
                            <span>${dept.total_roles} Job Roles</span>
                            <div class="flex items-center gap-3">
                                <button onclick="openEditDeptModal(${dept.id})" class="text-primary hover:underline font-semibold flex items-center gap-1">Edit <i class="ri-pencil-line"></i></button>
                                <button onclick="openDepartmentDossier(${dept.id})" class="text-primary hover:underline font-semibold flex items-center gap-1">View Unit <i class="ri-eye-line"></i></button>
                            </div>
                        </div>
                    </div>
                `;
            });
            document.getElementById('departments-grid').innerHTML = html;
        }

        function renderRoles(roles) {
            var html = '';
            roles.forEach(function(role) {
                html += `
                    <tr class="table-row-hover transition-colors">
                        <td class="py-3 px-4 font-bold text-gray-900">${role.title}</td>
                        <td class="py-3 px-4 text-xs font-semibold text-gray-600">${role.name || 'Unassigned'}</td>
                        <td class="py-3 px-4 text-center font-bold text-gray-800">${role.staff_count}</td>
                        <td class="py-3 px-4"><span class="badge badge-permission">${role.access}</span></td>
                        <td class="py-3 px-4 text-center">
                            <button onclick="openEditRoleModal(${role.id})" class="text-gray-400 hover:text-primary transition-colors" title="Edit Role Permissions">
                                <i class="ri-edit-line text-lg"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });
            document.getElementById('roles-tbody').innerHTML = html;
        }

        // Open Edit Department Modal
        function openEditDeptModal(deptId) {
            const dept = globalDepartments.find(d => d.id == deptId);
            if (!dept) return;

            document.getElementById('edit_dept_id').value = dept.id;
            document.getElementById('edit_dept_code').value = dept.code;
            document.getElementById('edit_dept_name').value = dept.name;
            document.getElementById('edit_dept_hod').value = dept.hod || '';
            document.getElementById('edit_dept_description').value = dept.description || '';
            document.getElementById('edit_dept_is_teaching').checked = parseInt(dept.is_teaching) === 1;

            document.getElementById('edit-dept-error').classList.add('hidden');
            openModal('edit-dept-modal');
        }

        // Open Edit Role Modal
        function openEditRoleModal(roleId) {
            const role = globalRoles.find(r => r.id == roleId);
            if (!role) return;

            document.getElementById('edit_role_id').value = role.id;
            document.getElementById('edit_role_title').value = role.title;
            document.getElementById('edit_role_dept_id').value = role.department_id || '';
            document.getElementById('edit_role_access_level').value = role.access;

            document.getElementById('edit-role-error').classList.add('hidden');
            openModal('edit-role-modal');
        }

        // Fetch and Open Department Dossier Modal
        async function openDepartmentDossier(deptId) {
            const response = await api('department_dossier', { query: `&id=${deptId}` });
            if (!response.ok) {
                alert(response.error || 'Unable to fetch department dossier.');
                return;
            }

            const dept = response.department;
            const roles = response.roles || [];
            const employees = response.employees || [];

            document.getElementById('dossier-title').textContent = dept.name;
            document.getElementById('dossier-code').textContent = dept.code;
            document.getElementById('dossier-hod-name').textContent = dept.hod_full_name || 'No HoD Assigned';
            document.getElementById('dossier-hod-email').textContent = dept.hod_email || 'No email registered';
            document.getElementById('dossier-type').textContent = parseInt(dept.is_teaching) === 1 ? 'Teaching Department' : 'Non-Teaching / Support';
            document.getElementById('dossier-description').textContent = dept.description || 'No detailed description available for this department unit.';
            document.getElementById('dossier-staff-count').textContent = `${employees.length} Personnel`;
            document.getElementById('dossier-roles-count').textContent = `${roles.length} Roles Configured`;

            // Populate Roles Table in Dossier
            let rolesHtml = '';
            if (roles.length === 0) {
                rolesHtml = '<tr><td colspan="3" class="py-3 px-4 text-gray-400 text-center italic">No roles configured for this department yet.</td></tr>';
            } else {
                roles.forEach(r => {
                    rolesHtml += `
                        <tr class="hover:bg-gray-50">
                            <td class="py-2.5 px-4 font-bold text-gray-800">${r.title}</td>
                            <td class="py-2.5 px-4"><span class="badge badge-permission">${r.access}</span></td>
                            <td class="py-2.5 px-4 text-center font-bold text-gray-700">${r.staff_count}</td>
                        </tr>
                    `;
                });
            }
            document.getElementById('dossier-roles-tbody').innerHTML = rolesHtml;

            // Populate Staff Table in Dossier
            let staffHtml = '';
            if (employees.length === 0) {
                staffHtml = '<tr><td colspan="3" class="py-3 px-4 text-gray-400 text-center italic">No personnel assigned to this department yet.</td></tr>';
            } else {
                employees.forEach(e => {
                    staffHtml += `
                        <tr class="hover:bg-gray-50">
                            <td class="py-2.5 px-4 font-semibold text-gray-800">${e.full_name}</td>
                            <td class="py-2.5 px-4 text-gray-600">${e.role_title || 'Unassigned Role'}</td>
                            <td class="py-2.5 px-4 text-gray-500 font-mono text-[11px]">${e.email || 'N/A'}</td>
                        </tr>
                    `;
                });
            }
            document.getElementById('dossier-staff-tbody').innerHTML = staffHtml;

            openModal('dept-dossier-modal');
        }

        // Submit Listener: Add Department
        document.getElementById('process_department').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const fd = new FormData(ev.target);
            fd.set('is_teaching', fd.get('is_teaching') ? '1' : '0');

            const res = await api('add_department', { body: fd });
            const errorBox = document.getElementById('dept-error');
            if (!res.ok) {
                errorBox.textContent = res.error || 'Could not save.';
                errorBox.classList.remove('hidden');
                return;
            }

            ev.target.reset();
            loadData();
            closeModal('add-dept-modal');
        });

        // Submit Listener: Edit Department
        document.getElementById('process_edit_department').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const fd = new FormData(ev.target);
            fd.set('is_teaching', fd.get('is_teaching') ? '1' : '0');

            const res = await api('edit_department', { body: fd });
            const errorBox = document.getElementById('edit-dept-error');
            if (!res.ok) {
                errorBox.textContent = res.error || 'Could not update.';
                errorBox.classList.remove('hidden');
                return;
            }

            loadData();
            closeModal('edit-dept-modal');
        });

        // Submit Listener: Add Role
        document.getElementById('process_role').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const fd = new FormData(ev.target);
        
            const res = await api('add_role', { body: fd });
            const errorBox = document.getElementById('role-error');
            if (!res.ok) {
                errorBox.textContent = res.error || 'Could not save.';
                errorBox.classList.remove('hidden');
                return;
            }

            ev.target.reset();
            loadData();
            closeModal('add-role-modal');
        });

        // Submit Listener: Edit Role
        document.getElementById('process_edit_role').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const fd = new FormData(ev.target);

            const res = await api('edit_role', { body: fd });
            const errorBox = document.getElementById('edit-role-error');
            if (!res.ok) {
                errorBox.textContent = res.error || 'Could not update.';
                errorBox.classList.remove('hidden');
                return;
            }

            loadData();
            closeModal('edit-role-modal');
        });
    </script>
</body>
</html>