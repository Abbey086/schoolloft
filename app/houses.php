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

function allowed_house_colors(): array
{
    return ['TEAL', 'BLUE', 'AMBER', 'ROSE', 'INDIGO', 'EMERALD', 'PURPLE'];
}

function ensure_house_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS houses (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                name VARCHAR(120) NOT NULL,
                color VARCHAR(20) NOT NULL DEFAULT 'TEAL',
                patron_id INT UNSIGNED NULL,
                capacity INT UNSIGNED NULL,
                description TEXT NULL,
                points INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_houses_user_name (user_id, name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
    }
}

ensure_house_tables($pdo);


$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    if ($action === 'list') {
        try {
            $houseStmt = $pdo->prepare("
                SELECT
                    id,
                    name,
                    color,
                    patron_id,
                    capacity,
                    description,
                    points
                FROM houses
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $houseStmt->execute([$userId]);
            $houses = $houseStmt->fetchAll(PDO::FETCH_ASSOC);

            $employees = [];
            try {
                $employeeStmt = $pdo->prepare("
                    SELECT id, full_name, job_title
                    FROM employees
                    WHERE user_id = ?
                    ORDER BY full_name ASC
                ");
                $employeeStmt->execute([$userId]);
                $employees = $employeeStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $employees = [];
            }

            $patronMap = [];
            foreach ($employees as $employee) {
                $patronMap[(int) $employee['id']] = $employee['full_name'];
            }

            $memberCounts = [];

            try {
                $memberStmt = $pdo->prepare("
                    SELECT house_id, COUNT(*) AS total
                    FROM students
                    WHERE user_id = ? AND house_id IS NOT NULL
                    GROUP BY house_id
                ");
                $memberStmt->execute([$userId]);

                while ($row = $memberStmt->fetch(PDO::FETCH_ASSOC)) {
                    $memberCounts[(int) $row['house_id']] = (int) $row['total'];
                }
            } catch (PDOException $e) {
                try {
                    $memberStmt = $pdo->prepare("
                        SELECT house_id, COUNT(*) AS total
                        FROM house_members
                        WHERE user_id = ?
                        GROUP BY house_id
                    ");
                    $memberStmt->execute([$userId]);

                    while ($row = $memberStmt->fetch(PDO::FETCH_ASSOC)) {
                        $memberCounts[(int) $row['house_id']] = (int) $row['total'];
                    }
                } catch (PDOException $e2) {
                }
            }

            foreach ($houses as &$house) {
                $house['patron_name'] = !empty($house['patron_id'])
                    ? ($patronMap[(int) $house['patron_id']] ?? null)
                    : null;

                $house['member_count'] = $memberCounts[(int) $house['id']] ?? 0;
            }
            unset($house);

            json_out([
                'ok' => true,
                'houses' => $houses,
                'employees' => $employees,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load houses.'], 500);
        }
    }

    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM houses
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);
            $house = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$house) {
                json_out(['ok' => false, 'error' => 'House not found.'], 404);
            }

            $patronName = null;
            if (!empty($house['patron_id'])) {
                try {
                    $patronStmt = $pdo->prepare("
                        SELECT full_name
                        FROM employees
                        WHERE id = ? AND user_id = ?
                    ");
                    $patronStmt->execute([(int) $house['patron_id'], $userId]);
                    $patronName = $patronStmt->fetchColumn() ?: null;
                } catch (PDOException $e) {
                    $patronName = null;
                }
            }

            $memberCount = 0;

            try {
                $memberStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM students
                    WHERE user_id = ? AND house_id = ?
                ");
                $memberStmt->execute([$userId, $id]);
                $memberCount = (int) $memberStmt->fetchColumn();
            } catch (PDOException $e) {
                try {
                    $memberStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM house_members
                        WHERE user_id = ? AND house_id = ?
                    ");
                    $memberStmt->execute([$userId, $id]);
                    $memberCount = (int) $memberStmt->fetchColumn();
                } catch (PDOException $e2) {
                    $memberCount = 0;
                }
            }

            $house['patron_name'] = $patronName;
            $house['member_count'] = $memberCount;

            json_out(['ok' => true, 'house' => $house]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load house.'], 500);
        }
    }

    if (($action === 'create' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $name = str_field($_POST, 'name');
        $color = strtoupper(str_field($_POST, 'color', 'TEAL'));
        $patronId = ($_POST['patron_id'] ?? '') !== '' ? (int) $_POST['patron_id'] : null;
        $description = str_field($_POST, 'description') !== '' ? str_field($_POST, 'description') : null;

        $capacityRaw = str_field($_POST, 'capacity');
        $capacity = null;

        if ($capacityRaw !== '') {
            $capacityInt = filter_var($capacityRaw, FILTER_VALIDATE_INT);
            if ($capacityInt !== false && $capacityInt >= 0) {
                $capacity = $capacityInt;
            }
        }

        if ($name === '') {
            json_out(['ok' => false, 'error' => 'House name is required.'], 422);
        }

        if (!in_array($color, allowed_house_colors(), true)) {
            json_out(['ok' => false, 'error' => 'Please select a valid theme color.'], 422);
        }

        if ($patronId !== null) {
            try {
                $checkPatron = $pdo->prepare("
                    SELECT id
                    FROM employees
                    WHERE id = ? AND user_id = ?
                ");
                $checkPatron->execute([$patronId, $userId]);

                if (!$checkPatron->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Invalid house patron selected.'], 422);
                }
            } catch (PDOException $e) {
                json_out(['ok' => false, 'error' => 'Employee records are not available.'], 422);
            }
        }

        if ($action === 'update') {
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Missing house id.'], 422);
            }

            $own = $pdo->prepare("SELECT id FROM houses WHERE id = ? AND user_id = ?");
            $own->execute([$id, $userId]);

            if (!$own->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'House not found.'], 404);
            }
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO houses (
                        user_id,
                        name,
                        color,
                        patron_id,
                        capacity,
                        description,
                        points
                    ) VALUES (?, ?, ?, ?, ?, ?, 0)
                ");

                $stmt->execute([
                    $userId,
                    $name,
                    $color,
                    $patronId,
                    $capacity,
                    $description,
                ]);

                json_out([
                    'ok' => true,
                    'message' => 'House created successfully.',
                    'house_id' => (int) $pdo->lastInsertId(),
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE houses SET
                        name = ?,
                        color = ?,
                        patron_id = ?,
                        capacity = ?,
                        description = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $name,
                    $color,
                    $patronId,
                    $capacity,
                    $description,
                    $id,
                    $userId,
                ]);

                json_out(['ok' => true, 'message' => 'House updated successfully.']);
            }
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That house name already exists.'
                : 'Could not save the house.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid house.'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM houses WHERE id = ? AND user_id = ?");
        $check->execute([$id, $userId]);

        if (!$check->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'House not found.'], 404);
        }

        try {
            $pdo->beginTransaction();

            try {
                $unlinkStudents = $pdo->prepare("
                    UPDATE students
                    SET house_id = NULL
                    WHERE user_id = ? AND house_id = ?
                ");
                $unlinkStudents->execute([$userId, $id]);
            } catch (PDOException $e) {
            }

            try {
                $deleteMembers = $pdo->prepare("
                    DELETE FROM house_members
                    WHERE user_id = ? AND house_id = ?
                ");
                $deleteMembers->execute([$userId, $id]);
            } catch (PDOException $e) {
            }

            $deleteHouse = $pdo->prepare("
                DELETE FROM houses
                WHERE id = ? AND user_id = ?
            ");
            $deleteHouse->execute([$id, $userId]);

            $pdo->commit();

            json_out(['ok' => true, 'message' => 'House deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not delete the house.'], 422);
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
    <title>School Loft - Houses Management</title>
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

        .house-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .house-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 18px -10px rgba(13, 148, 136, 0.25);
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
                    <span class="text-primary opacity-100">Houses</span> Management
                </h2>
                <p class="text-sm text-gray-500 mt-1">Configure student residential houses, assign patrons, and monitor house statistics</p>
            </div>

            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="openAddHouseModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Add New House
                </button>
            </div>
        </div>

        <!-- Students Management Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="students.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">View Students</a>
            <a href="add_student.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Student</a>
            <a href="houses.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Houses Management</a>
            <a href="attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Attendance Logs</a>
            <a href="disciplinary.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Disciplinary</a>
            <a href="alumni.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Alumni Records</a>
        </nav>

        <!-- Houses Container -->
        <div id="houses-container" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 animate-fade-in-up">
            Loading houses&hellip;
        </div>
    </main>

    <!-- Modal: Add / Edit House -->
    <div id="house-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2" id="house-modal-title">
                    <i class="ri-add-line"></i> Add New House
                </h3>
                <button type="button" onclick="closeModal('house-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="house-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="f-id" value="">

                <div id="house-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">House Name *</label>
                    <input type="text" name="name" id="f-name" required class="form-input" placeholder="e.g. Lumumba House">
                </div>

                <div class="form-group">
                    <label class="form-label">Theme Color *</label>
                    <select name="color" id="f-color" required class="form-input">
                        <option value="">Select the primary color identifier for the house</option>
                        <option value="TEAL">Teal</option>
                        <option value="BLUE">Blue</option>
                        <option value="AMBER">Amber</option>
                        <option value="ROSE">Rose</option>
                        <option value="INDIGO">Indigo</option>
                        <option value="EMERALD">Emerald</option>
                        <option value="PURPLE">Purple</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">House Patron / Master</label>
                    <select name="patron_id" id="f-patron_id" class="form-input">
                        <option value="">Select Staff Member...</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Capacity (Optional)</label>
                    <input type="number" name="capacity" id="f-capacity" min="0" class="form-input" placeholder="e.g. 150">
                </div>

                <div class="form-group">
                    <label class="form-label">Description / Motto</label>
                    <textarea name="description" id="f-description" rows="3" class="form-input" placeholder="e.g. Strength in Unity"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('house-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="house-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save House</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Delete House -->
    <div id="delete-house-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-red-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-delete-bin-line"></i> Confirm House Deletion
                </h3>
                <button type="button" onclick="closeModal('delete-house-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="delete-house-form" class="p-6">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="delete-house-id" value="">

                <div id="delete-house-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <p class="text-sm text-gray-600">
                    Are you sure you want to delete
                    <span id="delete-house-label" class="font-bold text-gray-900"></span>?
                    Students linked to this house will be unassigned.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-house-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-house-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete House</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let houses = [];
        let employees = [];

        const HOUSE_COLORS = {
            TEAL: {
                bg: 'bg-teal-100',
                text: 'text-teal-800',
                border: 'border-teal-200',
                top: 'border-teal-500'
            },
            BLUE: {
                bg: 'bg-blue-100',
                text: 'text-blue-800',
                border: 'border-blue-200',
                top: 'border-blue-500'
            },
            AMBER: {
                bg: 'bg-amber-100',
                text: 'text-amber-800',
                border: 'border-amber-200',
                top: 'border-amber-500'
            },
            ROSE: {
                bg: 'bg-rose-100',
                text: 'text-rose-800',
                border: 'border-rose-200',
                top: 'border-rose-500'
            },
            INDIGO: {
                bg: 'bg-indigo-100',
                text: 'text-indigo-800',
                border: 'border-indigo-200',
                top: 'border-indigo-500'
            },
            EMERALD: {
                bg: 'bg-emerald-100',
                text: 'text-emerald-800',
                border: 'border-emerald-200',
                top: 'border-emerald-500'
            },
            PURPLE: {
                bg: 'bg-purple-100',
                text: 'text-purple-800',
                border: 'border-purple-200',
                top: 'border-purple-500'
            }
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

        function formatNumber(value) {
            return Number(value || 0).toLocaleString();
        }

        function initials(name) {
            return (name || '')
                .trim()
                .split(/\s+/)
                .filter(Boolean)
                .slice(0, 2)
                .map(word => word[0].toUpperCase())
                .join('') || '?';
        }

        function getColor(color) {
            return HOUSE_COLORS[color] || HOUSE_COLORS.TEAL;
        }

        function findHouse(id) {
            return houses.find(h => String(h.id) === String(id));
        }

        async function api(action, opts = {}) {
            const isPost = !!opts.body;
            const url = isPost
                ? `?action=${encodeURIComponent(action)}`
                : `?action=${encodeURIComponent(action)}${opts.query || ''}`;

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

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load houses.', true);
                return;
            }

            houses = data.houses;
            employees = data.employees;

            renderHouses();
            populatePatronSelect();
        }

        function populatePatronSelect() {
            const select = document.getElementById('f-patron_id');
            const currentValue = select.value;

            select.innerHTML = '<option value="">Select Staff Member...</option>' +
                employees.map(emp => {
                    const title = emp.job_title ? ` — ${escapeHtml(emp.job_title)}` : '';
                    return `<option value="${emp.id}">${escapeHtml(emp.full_name)}${title}</option>`;
                }).join('');

            select.value = currentValue;
        }

        /* ---------------------------------------------------------------
           Rendering
        --------------------------------------------------------------- */

        function renderHouses() {
            const container = document.getElementById('houses-container');

            if (!houses.length) {
                container.innerHTML = `
                    <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-lg p-10 text-center text-gray-500 text-sm">
                        No houses yet. Click “Add New House” to create your first house.
                    </div>
                `;
                return;
            }

            container.innerHTML = houses.map(houseCard).join('');
        }

        function houseCard(house) {
            const color = getColor(house.color);
            const firstLetter = escapeHtml((house.name || '?').trim().charAt(0).toUpperCase());
            const patronName = house.patron_name || 'Not assigned';
            const patronInitials = house.patron_name ? escapeHtml(initials(house.patron_name)) : '—';
            const capacityText = house.capacity !== null && house.capacity !== undefined
                ? `Capacity: ${formatNumber(house.capacity)}`
                : 'Capacity not set';

            return `
                <div class="house-card bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden border-t-4 ${color.top}">
                    <div class="p-5 flex items-start justify-between gap-3">
                        <div class="flex items-center gap-4">
                            <div class="w-14 h-14 rounded-xl ${color.bg} ${color.text} border ${color.border} flex items-center justify-center text-2xl font-black shrink-0">
                                ${firstLetter}
                            </div>

                            <div>
                                <h3 class="font-bold text-lg text-gray-800 leading-snug">${escapeHtml(house.name)}</h3>
                                <p class="text-xs text-gray-500 mt-1">${escapeHtml(house.description || 'Residential house')}</p>
                            </div>
                        </div>

                        <span class="px-2 py-1 rounded-full border text-[10px] font-bold uppercase ${color.bg} ${color.text} ${color.border} shrink-0">
                            ${escapeHtml(house.color)}
                        </span>
                    </div>

                    <div class="px-5 pb-4 grid grid-cols-2 gap-3">
                        <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                            <div class="text-[10px] font-bold uppercase text-gray-400">Total Members</div>
                            <div class="text-xl font-black text-gray-800 mt-0.5">${formatNumber(house.member_count)}</div>
                        </div>

                        <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                            <div class="text-[10px] font-bold uppercase text-gray-400">Current Points</div>
                            <div class="text-xl font-black text-gray-800 mt-0.5">${formatNumber(house.points)}</div>
                        </div>
                    </div>

                    <div class="px-5 pb-4 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div class="text-[10px] font-bold uppercase text-gray-400">House Patron / Master</div>
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="w-7 h-7 rounded-full ${color.bg} ${color.text} border ${color.border} flex items-center justify-center text-[10px] font-bold shrink-0">
                                    ${patronInitials}
                                </div>
                                <div class="text-xs font-semibold text-gray-700 truncate">${escapeHtml(patronName)}</div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <div class="text-[10px] font-bold uppercase text-gray-400">House Captain</div>
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="w-7 h-7 rounded-full bg-gray-100 text-gray-500 border border-gray-200 flex items-center justify-center text-[10px] font-bold shrink-0">
                                    —
                                </div>
                                <div class="text-xs font-semibold text-gray-700 truncate">Not assigned</div>
                            </div>
                        </div>

                        <div class="text-[11px] text-gray-500 font-medium">${escapeHtml(capacityText)}</div>
                    </div>

                    <div class="px-5 pb-5 flex flex-wrap gap-2">
                        <button type="button" onclick="openEditHouseModal(${house.id})" class="px-3 py-2 rounded border border-gray-300 text-gray-700 text-xs font-bold hover:bg-gray-50 transition-colors">
                            Edit House
                        </button>

                        <a href="roster.php?house=${encodeURIComponent(house.id)}" class="px-3 py-2 rounded border border-gray-300 text-gray-700 text-xs font-bold hover:bg-gray-50 transition-colors">
                            View Roster
                        </a>

                        <button type="button" onclick="openDeleteHouseModal(${house.id})" class="px-3 py-2 rounded border border-red-200 text-red-600 text-xs font-bold hover:bg-red-50 transition-colors">
                            Delete
                        </button>
                    </div>
                </div>
            `;
        }

        /* ---------------------------------------------------------------
           Modal logic
        --------------------------------------------------------------- */

        function openAddHouseModal() {
            const form = document.getElementById('house-form');
            form.reset();

            document.getElementById('house-error').classList.add('hidden');
            document.getElementById('f-id').value = '';
            document.getElementById('house-modal-title').innerHTML = '<i class="ri-add-line"></i> Add New House';
            document.getElementById('house-submit').textContent = 'Save House';

            populatePatronSelect();

            openModal('house-modal');
        }

        function openEditHouseModal(id) {
            const house = findHouse(id);
            if (!house) return;

            const form = document.getElementById('house-form');
            form.reset();

            document.getElementById('house-error').classList.add('hidden');
            document.getElementById('house-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit House';
            document.getElementById('house-submit').textContent = 'Update House';

            populatePatronSelect();

            document.getElementById('f-id').value = house.id;
            document.getElementById('f-name').value = house.name || '';
            document.getElementById('f-color').value = house.color || 'TEAL';
            document.getElementById('f-patron_id').value = house.patron_id || '';
            document.getElementById('f-capacity').value = house.capacity ?? '';
            document.getElementById('f-description').value = house.description || '';

            openModal('house-modal');
        }

        function openDeleteHouseModal(id) {
            const house = findHouse(id);
            if (!house) return;

            document.getElementById('delete-house-id').value = house.id;
            document.getElementById('delete-house-label').textContent = house.name;
            document.getElementById('delete-house-error').classList.add('hidden');

            openModal('delete-house-modal');
        }

        /* ---------------------------------------------------------------
           Form submissions
        --------------------------------------------------------------- */

        document.getElementById('house-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const id = document.getElementById('f-id').value;
            const action = id ? 'update' : 'create';

            const data = await postForm(
                action,
                form,
                'house-error',
                'house-submit'
            );

            if (data) {
                toast(data.message || 'House saved successfully.');
                closeModal('house-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('delete-house-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;

            const data = await postForm(
                'delete',
                form,
                'delete-house-error',
                'delete-house-submit'
            );

            if (data) {
                toast(data.message || 'House deleted successfully.');
                closeModal('delete-house-modal');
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