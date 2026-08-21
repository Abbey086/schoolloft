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

function allowed_completion_levels(): array
{
    return ['OLEVEL', 'ALEVEL', 'PRIMARY', 'OTHER'];
}

function is_tertiary(?string $value): bool
{
    if ($value === null || trim($value) === '') {
        return false;
    }

    $keywords = [
        'university',
        'college',
        'institute',
        'tertiary',
        'campus',
        'polytechnic',
        'academy',
        'school of',
    ];

    $lower = strtolower($value);

    foreach ($keywords as $keyword) {
        if (strpos($lower, $keyword) !== false) {
            return true;
        }
    }

    return false;
}

function ensure_alumni_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS alumni_records (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                full_name VARCHAR(150) NOT NULL,
                graduation_year INT UNSIGNED NOT NULL,
                completion_level VARCHAR(20) NULL,
                uneb_index VARCHAR(80) NULL,
                primary_phone VARCHAR(60) NOT NULL,
                whatsapp_phone VARCHAR(60) NULL,
                email VARCHAR(150) NULL,
                current_institution VARCHAR(180) NULL,
                phone_verified TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_alumni_user_year (user_id, graduation_year),
                KEY idx_alumni_level (completion_level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if table already exists or DDL is restricted.
    }
}

ensure_alumni_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST ALUMNI
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        $records = [];

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM alumni_records
                WHERE user_id = ?
                ORDER BY graduation_year DESC, full_name ASC
            ");
            $stmt->execute([$userId]);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $records = [];
        }

        $total = count($records);
        $verifiedPhones = 0;
        $tertiaryCount = 0;
        $latestYear = 0;

        foreach ($records as $record) {
            if ((int) $record['phone_verified'] === 1 && trim((string) $record['primary_phone']) !== '') {
                $verifiedPhones++;
            }

            if (is_tertiary($record['current_institution'] ?? null)) {
                $tertiaryCount++;
            }

            $year = (int) $record['graduation_year'];
            if ($year > $latestYear) {
                $latestYear = $year;
            }
        }

        json_out([
            'ok' => true,
            'records' => $records,
            'stats' => [
                'total' => $total,
                'verified_phones' => $verifiedPhones,
                'tertiary' => $tertiaryCount,
                'latest_cohort' => $latestYear > 0 ? 'Class of ' . $latestYear : '—',
            ],
        ]);
    }

    /* ---------------------------------------------------------------------
       GET ONE ALUMNUS
    --------------------------------------------------------------------- */
    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM alumni_records
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                json_out(['ok' => false, 'error' => 'Alumni record not found.'], 404);
            }

            json_out(['ok' => true, 'record' => $record]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load alumni record.'], 500);
        }
    }

    /* ---------------------------------------------------------------------
       CREATE / UPDATE ALUMNUS
    --------------------------------------------------------------------- */
    if (($action === 'create' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $fullName = str_field($_POST, 'full_name');
        $graduationYearRaw = str_field($_POST, 'graduation_year');
        $completionLevel = strtoupper(str_field($_POST, 'completion_level'));
        $unebIndex = str_field($_POST, 'uneb_index') !== '' ? str_field($_POST, 'uneb_index') : null;
        $primaryPhone = str_field($_POST, 'primary_phone');
        $whatsappPhone = str_field($_POST, 'whatsapp_phone') !== '' ? str_field($_POST, 'whatsapp_phone') : null;
        $email = str_field($_POST, 'email') !== '' ? str_field($_POST, 'email') : null;
        $currentInstitution = str_field($_POST, 'current_institution') !== '' ? str_field($_POST, 'current_institution') : null;
        $phoneVerified = isset($_POST['phone_verified']) ? 1 : 0;

        $graduationYear = filter_var($graduationYearRaw, FILTER_VALIDATE_INT);
        $currentYear = (int) date('Y');

        $errors = [];

        if ($fullName === '') {
            $errors[] = 'Full name is required.';
        }

        if ($graduationYear === false || $graduationYear < 1900 || $graduationYear > $currentYear + 1) {
            $errors[] = 'Please select a valid graduation year.';
        }

        if ($primaryPhone === '') {
            $errors[] = 'Primary phone number is required.';
        }

        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email address is invalid.';
        }

        if ($completionLevel !== '' && !in_array($completionLevel, allowed_completion_levels(), true)) {
            $completionLevel = null;
        }

        if ($completionLevel === '') {
            $completionLevel = null;
        }

        if ($errors) {
            json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO alumni_records (
                        user_id,
                        full_name,
                        graduation_year,
                        completion_level,
                        uneb_index,
                        primary_phone,
                        whatsapp_phone,
                        email,
                        current_institution,
                        phone_verified
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $fullName,
                    $graduationYear,
                    $completionLevel,
                    $unebIndex,
                    $primaryPhone,
                    $whatsappPhone,
                    $email,
                    $currentInstitution,
                    $phoneVerified,
                ]);

                json_out([
                    'ok' => true,
                    'message' => 'Alumni record saved successfully.',
                    'alumni_id' => (int) $pdo->lastInsertId(),
                ]);
            } else {
                if ($id <= 0) {
                    json_out(['ok' => false, 'error' => 'Missing alumni record id.'], 422);
                }

                $own = $pdo->prepare("SELECT id FROM alumni_records WHERE id = ? AND user_id = ?");
                $own->execute([$id, $userId]);

                if (!$own->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Alumni record not found.'], 404);
                }

                $stmt = $pdo->prepare("
                    UPDATE alumni_records SET
                        full_name = ?,
                        graduation_year = ?,
                        completion_level = ?,
                        uneb_index = ?,
                        primary_phone = ?,
                        whatsapp_phone = ?,
                        email = ?,
                        current_institution = ?,
                        phone_verified = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $fullName,
                    $graduationYear,
                    $completionLevel,
                    $unebIndex,
                    $primaryPhone,
                    $whatsappPhone,
                    $email,
                    $currentInstitution,
                    $phoneVerified,
                    $id,
                    $userId,
                ]);

                json_out(['ok' => true, 'message' => 'Alumni record updated successfully.']);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not save alumni record.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE ALUMNUS
    --------------------------------------------------------------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid alumni record.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM alumni_records WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);

        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Alumni record not found.'], 404);
        }

        try {
            $stmt = $pdo->prepare("DELETE FROM alumni_records WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);

            json_out(['ok' => true, 'message' => 'Alumni record deleted.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not delete alumni record.'], 422);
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
    <title>School Loft - Alumni Records</title>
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

        .phone-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            font-family: monospace;
            font-size: 0.75rem;
            padding: 0.2rem 0.45rem;
            background-color: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
            border-radius: 0.25rem;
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
                    <span class="text-primary opacity-100">Alumni</span> Records
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage graduated student archives, updated phone numbers, and alumni engagement</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button onclick="openBroadcastModal()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-broadcast-line text-base text-gray-500"></i> Broadcast SMS/WhatsApp
                </button>

                <button onclick="openAddModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-user-add-line text-lg"></i> Add Alumni Record
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="students.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">View Students</a>
            <a href="add_student.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Student</a>
            <a href="houses.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Houses Management</a>
            <a href="attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Attendance Logs</a>
            <a href="disciplinary.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Disciplinary</a>
            <a href="alumni.php" class="p-3 bg-primary text-white font-semibold whitespace-nowrap">Alumni Records</a>
        </nav>

        <!-- Stats -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <div class="text-xs text-gray-500 font-bold uppercase mb-1">Total Archived Alumni</div>
                <div class="text-2xl font-black text-gray-800" id="stat-total">0</div>
            </div>

            <div class="stat-card bg-emerald-50 p-4 rounded-lg border border-emerald-200 shadow-sm">
                <div class="text-xs text-emerald-700 font-bold uppercase mb-1">With Verified Phone No.</div>
                <div class="text-2xl font-black text-emerald-700" id="stat-verified">0</div>
            </div>

            <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
                <div class="text-xs text-blue-700 font-bold uppercase mb-1">University / Tertiary</div>
                <div class="text-2xl font-black text-blue-700" id="stat-tertiary">0</div>
            </div>

            <div class="stat-card bg-teal-50 p-4 rounded-lg border border-teal-200 shadow-sm">
                <div class="text-xs text-teal-800 font-bold uppercase mb-1">Latest Grad Cohort</div>
                <div class="text-2xl font-black text-teal-800" id="stat-latest">—</div>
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
                        placeholder="Search by name, UNEB index, phone number, email, or institution..."
                        class="w-full pl-9 pr-4 py-2 border rounded text-sm bg-gray-50 focus:outline-none focus:border-primary"
                    >
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-2 xl:w-auto">
                    <select id="filter-year" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Graduation Years</option>
                    </select>

                    <select id="filter-level" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">Completion Level</option>
                        <option value="OLEVEL">O-Level (UCE)</option>
                        <option value="ALEVEL">A-Level (UACE)</option>
                        <option value="PRIMARY">Primary (PLE)</option>
                        <option value="OTHER">Other</option>
                    </select>

                    <select id="filter-verified" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">Phone Verification</option>
                        <option value="YES">Verified Only</option>
                        <option value="NO">Not Verified</option>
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
                            <th class="py-3 px-4 min-w-64">Alumnus Name</th>
                            <th class="py-3 px-4 w-32">Grad Year</th>
                            <th class="py-3 px-4 min-w-48">Primary Phone No.</th>
                            <th class="py-3 px-4 min-w-48">Alt / WhatsApp No.</th>
                            <th class="py-3 px-4 min-w-64">Current Institution / Status</th>
                            <th class="py-3 px-4 w-28 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="alumni-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td colspan="6" class="py-8 text-center text-gray-400 text-sm">Loading alumni records&hellip;</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-gray-50 border-t border-gray-200 p-4 flex flex-wrap items-center justify-between gap-3 text-xs text-gray-500">
                <div id="pagination-summary">Showing 0 of 0 alumni records</div>
                <div class="flex items-center gap-1" id="pagination-controls"></div>
            </div>
        </div>
    </main>

    <!-- Modal: Add / Edit Alumni -->
    <div id="alumni-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2" id="alumni-modal-title">
                    <i class="ri-user-add-line"></i> Register New Alumnus
                </h3>
                <button type="button" onclick="closeModal('alumni-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="alumni-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="f-id" value="">

                <div id="alumni-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group md:col-span-2">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="full_name" id="f-full_name" required class="form-input" placeholder="e.g. Okello David">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Graduation Year *</label>
                        <select name="graduation_year" id="f-graduation_year" required class="form-input"></select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Completion Level</label>
                        <select name="completion_level" id="f-completion_level" class="form-input">
                            <option value="">Select Level</option>
                            <option value="OLEVEL">O-Level (UCE)</option>
                            <option value="ALEVEL">A-Level (UACE)</option>
                            <option value="PRIMARY">Primary (PLE)</option>
                            <option value="OTHER">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">UNEB Index Number</label>
                        <input type="text" name="uneb_index" id="f-uneb_index" class="form-input font-mono" placeholder="e.g. U0082/501">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Primary Phone Number *</label>
                        <input type="tel" name="primary_phone" id="f-primary_phone" required class="form-input" placeholder="e.g. +256 772 000 000">
                        <p class="text-xs text-gray-400 mt-1">Used for official SMS notices and verification.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label">WhatsApp / Alt Phone Number</label>
                        <input type="tel" name="whatsapp_phone" id="f-whatsapp_phone" class="form-input" placeholder="e.g. +256 701 000 000">
                        <p class="text-xs text-gray-400 mt-1">For broadcast groups & alumni chat connection.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" id="f-email" class="form-input" placeholder="e.g. alumni@example.com">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Current University / Employer / Occupation</label>
                        <input type="text" name="current_institution" id="f-current_institution" class="form-input" placeholder="e.g. Makerere University">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="flex items-center gap-2 text-sm text-gray-700 font-medium cursor-pointer">
                            <input type="checkbox" name="phone_verified" id="f-phone_verified" class="rounded text-primary focus:ring-primary h-4 w-4">
                            Mark phone number as verified
                        </label>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100 mt-2">
                    <button type="button" onclick="closeModal('alumni-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="alumni-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Record</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: View Alumni -->
    <div id="view-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-user-line"></i> Alumni Dossier
                </h3>
                <button type="button" onclick="closeModal('view-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-y-auto space-y-3 text-sm" id="view-modal-body"></div>

            <div class="px-6 pb-6 flex justify-end gap-3">
                <button type="button" onclick="closeModal('view-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
                <button type="button" id="view-edit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Edit Record</button>
            </div>
        </div>
    </div>

    <!-- Modal: Delete Alumni -->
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
                    Are you sure you want to delete
                    <span id="delete-label" class="font-bold text-gray-900"></span>?
                    This will permanently remove the alumni record.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Broadcast -->
    <div id="broadcast-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-broadcast-line"></i> Broadcast SMS / WhatsApp
                </h3>
                <button type="button" onclick="closeModal('broadcast-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-y-auto">
                <div class="bg-teal-50 border border-teal-200 rounded-lg p-4 text-sm text-teal-900 mb-4">
                    <div class="font-bold mb-1">Recipients</div>
                    <div id="broadcast-summary">0 alumni selected • 0 verified numbers</div>
                </div>

                <div class="form-group">
                    <label class="flex items-center gap-2 text-sm text-gray-700 font-medium cursor-pointer">
                        <input type="checkbox" id="broadcast-verified-only" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                        Only include verified phone numbers
                    </label>
                </div>

                <div class="form-group">
                    <label class="form-label">Message Draft</label>
                    <textarea id="broadcast-message" rows="5" class="form-input" placeholder="Type your alumni broadcast message here..."></textarea>
                </div>

                <p class="text-xs text-gray-400">
                    SMS/WhatsApp gateway integration can be connected later. For now, copy the recipient numbers or export them as CSV.
                </p>
            </div>

            <div class="px-6 pb-6 flex flex-wrap justify-end gap-3">
                <button type="button" onclick="closeModal('broadcast-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
                <button type="button" onclick="copyBroadcastNumbers()" class="px-4 py-2 border rounded text-sm text-gray-700 font-bold hover:bg-gray-50 transition-colors flex items-center gap-1">
                    <i class="ri-clipboard-line"></i> Copy Phone Numbers
                </button>
                <button type="button" onclick="exportBroadcastRecipients()" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm flex items-center gap-1">
                    <i class="ri-download-2-line"></i> Export Recipients CSV
                </button>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/fuse.js/7.0.0/fuse.min.js"></script>
    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let alumni = [];
        let fuse = null;

        let currentPage = 1;
        const PAGE_SIZE = 10;
        let lastFilteredList = [];

        const LEVEL_LABELS = {
            OLEVEL: 'O-Level (UCE)',
            ALEVEL: 'A-Level (UACE)',
            PRIMARY: 'Primary (PLE)',
            OTHER: 'Other'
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

        function levelLabel(level) {
            return LEVEL_LABELS[level] || level || '';
        }

        function verifiedBadge(verified) {
            if (Number(verified) === 1) {
                return '<span class="inline-flex items-center px-2 py-0.5 rounded-full border bg-emerald-50 text-emerald-700 border-emerald-200 text-[10px] font-bold uppercase">Verified</span>';
            }

            return '<span class="inline-flex items-center px-2 py-0.5 rounded-full border bg-gray-100 text-gray-500 border-gray-200 text-[10px] font-bold uppercase">Not Verified</span>';
        }

        function findRecord(id) {
            return alumni.find(r => String(r.id) === String(id));
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load alumni records.', true);
                return;
            }

            alumni = data.records;

            renderStats(data.stats);
            populateYearFilter();

            fuse = new Fuse(alumni, {
                keys: [
                    'full_name',
                    'uneb_index',
                    'primary_phone',
                    'whatsapp_phone',
                    'email',
                    'current_institution',
                    'graduation_year'
                ],
                threshold: 0.35,
                ignoreLocation: true,
            });

            applyFilters();
        }

        function renderStats(stats) {
            document.getElementById('stat-total').textContent = stats.total || 0;
            document.getElementById('stat-verified').textContent = stats.verified_phones || 0;
            document.getElementById('stat-tertiary').textContent = stats.tertiary || 0;
            document.getElementById('stat-latest').textContent = stats.latest_cohort || '—';
        }

        function populateYearFilter() {
            const years = [...new Set(alumni.map(r => Number(r.graduation_year)))].sort((a, b) => b - a);

            const select = document.getElementById('filter-year');
            const current = select.value;

            select.innerHTML = '<option value="">All Graduation Years</option>' +
                years.map(y => `<option value="${y}">Class of ${y}</option>`).join('');

            select.value = current;

            const formSelect = document.getElementById('f-graduation_year');
            const currentForm = formSelect.value;
            const thisYear = new Date().getFullYear();

            let options = '';
            for (let y = thisYear + 1; y >= 1980; y--) {
                options += `<option value="${y}">Class of ${y}</option>`;
            }

            formSelect.innerHTML = options;
            formSelect.value = currentForm || String(thisYear);
        }

        /* ---------------------------------------------------------------
           Filtering / search / pagination
        --------------------------------------------------------------- */

        function applyFilters() {
            const term = document.getElementById('search-input').value.trim();
            const year = document.getElementById('filter-year').value;
            const level = document.getElementById('filter-level').value;
            const verified = document.getElementById('filter-verified').value;

            let list = term
                ? fuse.search(term).map(r => r.item)
                : alumni.slice();

            if (year) {
                list = list.filter(r => String(r.graduation_year) === String(year));
            }

            if (level) {
                list = list.filter(r => r.completion_level === level);
            }

            if (verified === 'YES') {
                list = list.filter(r => Number(r.phone_verified) === 1);
            } else if (verified === 'NO') {
                list = list.filter(r => Number(r.phone_verified) !== 1);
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
            document.getElementById('filter-year').value = '';
            document.getElementById('filter-level').value = '';
            document.getElementById('filter-verified').value = '';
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
            const tbody = document.getElementById('alumni-tbody');

            if (!items.length) {
                tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">No alumni records match your search or filters.</td></tr>';
                return;
            }

            tbody.innerHTML = items.map(r => {
                const indexLine = [
                    r.uneb_index ? `INDEX: ${escapeHtml(r.uneb_index)}` : '',
                    r.completion_level ? `(${escapeHtml(levelLabel(r.completion_level))})` : ''
                ].filter(Boolean).join(' ');

                return `
                    <tr class="table-row-hover transition-colors">
                        <td class="py-3 px-4">
                            <div class="font-bold text-gray-900">${escapeHtml(r.full_name)}</div>
                            <div class="text-xs text-gray-500 font-mono mt-0.5">${indexLine || '—'}</div>
                        </td>

                        <td class="py-3 px-4 font-bold text-gray-700 whitespace-nowrap">Class of ${escapeHtml(r.graduation_year)}</td>

                        <td class="py-3 px-4">
                            <div class="phone-tag"><i class="ri-phone-line"></i> ${escapeHtml(r.primary_phone)}</div>
                            <div class="mt-1">${verifiedBadge(r.phone_verified)}</div>
                        </td>

                        <td class="py-3 px-4">
                            ${
                                r.whatsapp_phone
                                    ? `<div class="phone-tag"><i class="ri-whatsapp-line"></i> ${escapeHtml(r.whatsapp_phone)}</div>`
                                    : '<span class="text-gray-400">Not Provided</span>'
                            }
                        </td>

                        <td class="py-3 px-4">
                            <div class="font-semibold text-gray-800">${escapeHtml(r.current_institution || '—')}</div>
                            ${r.email ? `<div class="text-xs text-gray-500 mt-0.5">${escapeHtml(r.email)}</div>` : ''}
                        </td>

                        <td class="py-3 px-4">
                            <div class="flex items-center justify-center gap-1">
                                <button onclick="openView(${r.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="View"><i class="ri-eye-line text-lg"></i></button>
                                <button onclick="openEdit(${r.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="Edit"><i class="ri-edit-line text-lg"></i></button>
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

            document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} alumni records`;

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
            const form = document.getElementById('alumni-form');
            form.reset();

            document.getElementById('alumni-error').classList.add('hidden');
            document.getElementById('f-id').value = '';
        }

        function openAddModal() {
            resetForm();

            document.getElementById('alumni-modal-title').innerHTML = '<i class="ri-user-add-line"></i> Register New Alumnus';
            document.getElementById('alumni-submit').textContent = 'Save Record';
            document.getElementById('f-graduation_year').value = String(new Date().getFullYear());

            openModal('alumni-modal');
        }

        function openEdit(id) {
            const r = findRecord(id);
            if (!r) return;

            resetForm();

            document.getElementById('alumni-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Alumni Record';
            document.getElementById('alumni-submit').textContent = 'Update Record';

            document.getElementById('f-id').value = r.id;
            document.getElementById('f-full_name').value = r.full_name || '';
            document.getElementById('f-graduation_year').value = r.graduation_year || '';
            document.getElementById('f-completion_level').value = r.completion_level || '';
            document.getElementById('f-uneb_index').value = r.uneb_index || '';
            document.getElementById('f-primary_phone').value = r.primary_phone || '';
            document.getElementById('f-whatsapp_phone').value = r.whatsapp_phone || '';
            document.getElementById('f-email').value = r.email || '';
            document.getElementById('f-current_institution').value = r.current_institution || '';
            document.getElementById('f-phone_verified').checked = Number(r.phone_verified) === 1;

            openModal('alumni-modal');
        }

        document.getElementById('alumni-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const errorBox = document.getElementById('alumni-error');
            const btn = document.getElementById('alumni-submit');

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
                errorBox.textContent = data.error || 'Could not save alumni record.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Alumni record saved successfully.');
            closeModal('alumni-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           View / Delete
        --------------------------------------------------------------- */

        function openView(id) {
            const r = findRecord(id);
            if (!r) return;

            const rows = [
                ['Full Name', escapeHtml(r.full_name)],
                ['Graduation Year', `Class of ${escapeHtml(r.graduation_year)}`],
                ['Completion Level', escapeHtml(levelLabel(r.completion_level) || '—')],
                ['UNEB Index Number', escapeHtml(r.uneb_index || '—')],
                ['Primary Phone', `<span class="phone-tag">${escapeHtml(r.primary_phone)}</span>`],
                ['WhatsApp / Alt Phone', r.whatsapp_phone ? `<span class="phone-tag">${escapeHtml(r.whatsapp_phone)}</span>` : 'Not Provided'],
                ['Email Address', escapeHtml(r.email || '—')],
                ['Current Institution / Status', escapeHtml(r.current_institution || '—')],
                ['Phone Verification', verifiedBadge(r.phone_verified)],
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

            openModal('view-modal');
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
                errorBox.textContent = data.error || 'Could not delete alumni record.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Alumni record deleted.');
            closeModal('delete-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           Broadcast helpers
        --------------------------------------------------------------- */

        function openBroadcastModal() {
            updateBroadcastSummary();
            openModal('broadcast-modal');
        }

        function getBroadcastRecipients() {
            const verifiedOnly = document.getElementById('broadcast-verified-only').checked;

            let recipients = lastFilteredList.length ? lastFilteredList : alumni.slice();

            if (verifiedOnly) {
                recipients = recipients.filter(r => Number(r.phone_verified) === 1);
            }

            return recipients.filter(r => r.primary_phone);
        }

        function updateBroadcastSummary() {
            const recipients = getBroadcastRecipients();
            const verifiedCount = recipients.filter(r => Number(r.phone_verified) === 1).length;

            document.getElementById('broadcast-summary').textContent =
                `${recipients.length} alumni selected • ${verifiedCount} verified numbers`;
        }

        document.getElementById('broadcast-verified-only').addEventListener('change', updateBroadcastSummary);

        async function copyBroadcastNumbers() {
            const recipients = getBroadcastRecipients();

            if (!recipients.length) {
                toast('No recipient phone numbers available.', true);
                return;
            }

            const numbers = recipients.map(r => r.primary_phone).join(', ');

            try {
                await navigator.clipboard.writeText(numbers);
                toast('Phone numbers copied to clipboard.');
            } catch (err) {
                toast('Could not copy numbers automatically.', true);
            }
        }

        function csvEscape(value) {
            if (value === null || value === undefined) return '';
            return '"' + String(value).replace(/"/g, '""') + '"';
        }

        function exportBroadcastRecipients() {
            const recipients = getBroadcastRecipients();

            if (!recipients.length) {
                toast('No recipients to export.', true);
                return;
            }

            const headers = [
                'Full Name',
                'Primary Phone',
                'WhatsApp / Alt Phone',
                'Graduation Year',
                'Completion Level',
                'Current Institution / Status',
                'Verified'
            ];

            const rows = recipients.map(r => [
                r.full_name,
                r.primary_phone,
                r.whatsapp_phone || '',
                r.graduation_year,
                levelLabel(r.completion_level),
                r.current_institution || '',
                Number(r.phone_verified) === 1 ? 'Yes' : 'No'
            ]);

            const csv = [
                headers.map(csvEscape).join(','),
                ...rows.map(row => row.map(csvEscape).join(','))
            ].join("\n");

            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);

            const a = document.createElement('a');
            a.href = url;
            a.download = `alumni_broadcast_recipients_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);

            URL.revokeObjectURL(url);
            toast('Recipient list exported.');
        }

        /* ---------------------------------------------------------------
           Wiring
        --------------------------------------------------------------- */

        document.getElementById('search-input').addEventListener('input', debouncedApplyFilters);
        document.getElementById('filter-year').addEventListener('change', applyFilters);
        document.getElementById('filter-level').addEventListener('change', applyFilters);
        document.getElementById('filter-verified').addEventListener('change', applyFilters);

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>