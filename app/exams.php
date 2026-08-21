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

function allowed_exam_terms(): array
{
    return ['Term 1', 'Term 2', 'Term 3'];
}

function ensure_exam_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS exam_sets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                title VARCHAR(150) NOT NULL,
                short_code VARCHAR(30) NOT NULL,
                term VARCHAR(20) NOT NULL DEFAULT 'Term 1',
                academic_year INT UNSIGNED NOT NULL,
                report_weight DECIMAL(5,2) NOT NULL DEFAULT 0,
                include_report TINYINT(1) NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_exam_sets_user_year_term_code (user_id, academic_year, term, short_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if table already exists or DDL is restricted.
    }
}

ensure_exam_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST EXAM SETS
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        $activeTerm = 'Term 1';
        $activeYear = (int) date('Y');

        try {
            $stmt = $pdo->prepare("
                SELECT active_term, academic_year
                FROM school_profile
                WHERE user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($profile) {
                if (!empty($profile['active_term'])) {
                    $activeTerm = $profile['active_term'];
                }

                if (!empty($profile['academic_year'])) {
                    $activeYear = (int) $profile['academic_year'];
                }
            }
        } catch (PDOException $e) {
            // School profile not available.
        }

        $exams = [];

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM exam_sets
                WHERE user_id = ?
                ORDER BY academic_year DESC, term ASC, id DESC
            ");
            $stmt->execute([$userId]);
            $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $exams = [];
        }

        json_out([
            'ok' => true,
            'exams' => $exams,
            'active_term' => $activeTerm,
            'active_year' => $activeYear,
        ]);
    }

    /* ---------------------------------------------------------------------
       CREATE / UPDATE EXAM SET
    --------------------------------------------------------------------- */
    if (($action === 'create' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $title = str_field($_POST, 'title');
        $shortCode = strtoupper(str_field($_POST, 'short_code'));
        $term = str_field($_POST, 'term', 'Term 1');
        $academicYear = filter_var($_POST['academic_year'] ?? date('Y'), FILTER_VALIDATE_INT);
        $reportWeight = filter_var($_POST['report_weight'] ?? 0, FILTER_VALIDATE_FLOAT);
        $includeReport = isset($_POST['include_report']) ? 1 : 0;

        $errors = [];

        if ($title === '') {
            $errors[] = 'Exam set title is required.';
        }

        if ($shortCode === '') {
            $errors[] = 'Short code is required.';
        }

        if (!in_array($term, allowed_exam_terms(), true)) {
            $errors[] = 'Please select a valid academic term.';
        }

        if ($academicYear === false || $academicYear < 1990 || $academicYear > ((int) date('Y') + 10)) {
            $errors[] = 'Please select a valid academic year.';
        }

        if ($reportWeight === false) {
            $reportWeight = 0.0;
        }

        if ($reportWeight < 0) {
            $reportWeight = 0.0;
        }

        if ($reportWeight > 100) {
            $reportWeight = 100.0;
        }

        if ($errors) {
            json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO exam_sets (
                        user_id,
                        title,
                        short_code,
                        term,
                        academic_year,
                        report_weight,
                        include_report,
                        status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT')
                ");

                $stmt->execute([
                    $userId,
                    $title,
                    $shortCode,
                    $term,
                    $academicYear,
                    $reportWeight,
                    $includeReport,
                ]);

                json_out([
                    'ok' => true,
                    'message' => 'Exam set created successfully.',
                    'exam_id' => (int) $pdo->lastInsertId(),
                ]);
            } else {
                if ($id <= 0) {
                    json_out(['ok' => false, 'error' => 'Missing exam set id.'], 422);
                }

                $own = $pdo->prepare("SELECT id FROM exam_sets WHERE id = ? AND user_id = ?");
                $own->execute([$id, $userId]);

                if (!$own->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Exam set not found.'], 404);
                }

                $stmt = $pdo->prepare("
                    UPDATE exam_sets SET
                        title = ?,
                        short_code = ?,
                        term = ?,
                        academic_year = ?,
                        report_weight = ?,
                        include_report = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $title,
                    $shortCode,
                    $term,
                    $academicYear,
                    $reportWeight,
                    $includeReport,
                    $id,
                    $userId,
                ]);

                json_out(['ok' => true, 'message' => 'Exam set updated successfully.']);
            }
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That short code already exists for the selected term and academic year.'
                : 'Could not save the exam set.';

            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------------------------------------------------------------------
       TOGGLE LOCK
    --------------------------------------------------------------------- */
    if ($action === 'toggle_lock' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid exam set.'], 422);
        }

        try {
            $stmt = $pdo->prepare("SELECT status FROM exam_sets WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);
            $status = $stmt->fetchColumn();

            if ($status === false) {
                json_out(['ok' => false, 'error' => 'Exam set not found.'], 404);
            }

            $newStatus = $status === 'LOCKED' ? 'OPEN' : 'LOCKED';

            $stmt = $pdo->prepare("
                UPDATE exam_sets
                SET status = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$newStatus, $id, $userId]);

            json_out([
                'ok' => true,
                'message' => $newStatus === 'LOCKED'
                    ? 'Exam set locked. Marks entry is now closed.'
                    : 'Exam set unlocked. Marks entry is now open.',
                'status' => $newStatus,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not update exam set status.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE EXAM SET
    --------------------------------------------------------------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid exam set.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM exam_sets WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);

        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Exam set not found.'], 404);
        }

        try {
            $stmt = $pdo->prepare("DELETE FROM exam_sets WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);

            json_out(['ok' => true, 'message' => 'Exam set deleted successfully.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not delete exam set.'], 422);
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
    <title>School Loft - Examination Sets</title>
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

        .exam-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .exam-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 18px -12px rgba(13, 148, 136, 0.25);
            border-color: rgba(13, 148, 136, 0.35);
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
                    <span class="text-primary opacity-100">Exam</span> Sets
                </h2>
                <p class="text-sm text-gray-500 mt-1">Configure assessment periods, weightings, and report card inclusion rules</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button onclick="openAddModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Create Exam Set
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="academics.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
            <a href="classes.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Classes</a>
            <a href="subjects.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Subjects</a>
            <a href="exams.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Examinations</a>
            <a href="marks.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Marks Entries</a>
            <a href="reports.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Report Cards</a>
            <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
        </nav>

        <!-- Filters -->
        <div class="bg-white p-4 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up">
            <div class="flex flex-col xl:flex-row gap-3 xl:items-center justify-between">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 w-full xl:w-auto">
                    <select id="filter-year" class="form-input">
                        <option value="">All Academic Years</option>
                    </select>

                    <select id="filter-term" class="form-input">
                        <option value="">All Terms</option>
                        <option value="Term 1">Term One</option>
                        <option value="Term 2">Term Two</option>
                        <option value="Term 3">Term Three</option>
                    </select>

                    <button onclick="showAll()" class="px-4 py-2 border rounded-lg text-sm bg-white hover:bg-gray-50 transition-colors font-semibold">
                        Show All
                    </button>
                </div>

                <div class="bg-teal-50 border border-teal-200 rounded-lg px-4 py-2.5 text-xs font-bold text-teal-900 shrink-0">
                    Active Term: <span id="active-term-label">—</span>
                </div>
            </div>
        </div>

        <!-- Exam Sets -->
        <div class="mb-4 flex items-center justify-between gap-3 animate-fade-in-up">
            <h3 class="text-xs font-black uppercase text-gray-700 flex items-center gap-2">
                <i class="ri-file-list-3-line text-primary"></i> Examination Sets
            </h3>
            <div class="text-xs font-bold text-gray-500" id="exam-count-label">0 Exam Sets</div>
        </div>

        <div id="exam-container" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 animate-fade-in-up">
            <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-xl p-10 text-center text-gray-500 text-sm">
                Loading exam sets&hellip;
            </div>
        </div>
    </main>

    <!-- Modal: Add / Edit Exam Set -->
    <div id="exam-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2" id="exam-modal-title">
                    <i class="ri-add-line"></i> Create New Exam Set
                </h3>
                <button type="button" onclick="closeModal('exam-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="exam-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="f-id" value="">

                <div id="exam-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">Exam Set Title *</label>
                    <input type="text" name="title" id="f-title" required class="form-input" placeholder="e.g. End of Term">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Short Code *</label>
                        <input type="text" name="short_code" id="f-short_code" required class="form-input uppercase font-mono" placeholder="e.g. EOT">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Academic Term *</label>
                        <select name="term" id="f-term" required class="form-input">
                            <option value="Term 1">Term One</option>
                            <option value="Term 2">Term Two</option>
                            <option value="Term 3">Term Three</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Academic Year *</label>
                        <select name="academic_year" id="f-academic_year" required class="form-input"></select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Report Card Weighting (%)</label>
                        <input type="number" name="report_weight" id="f-report_weight" min="0" max="100" step="0.01" class="form-input" placeholder="e.g. 30">
                    </div>
                </div>

                <div class="form-group">
                    <label class="flex items-center gap-2 text-sm text-gray-700 font-medium cursor-pointer">
                        <input type="checkbox" name="include_report" id="f-include_report" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                        Include in End of Term Report Card
                    </label>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100 mt-2">
                    <button type="button" onclick="closeModal('exam-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="exam-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Exam Set</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Delete Exam Set -->
    <div id="delete-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-red-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-delete-bin-line"></i> Delete Exam Set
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
                    All student marks recorded under this exam set may become inaccessible.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete Permanently</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let exams = [];
        let activeTerm = 'Term 1';
        let activeYear = new Date().getFullYear();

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

        function findExam(id) {
            return exams.find(e => String(e.id) === String(id));
        }

        function statusBadge(status) {
            if (status === 'OPEN') {
                return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-emerald-50 text-emerald-700 border-emerald-200 text-[11px] font-bold uppercase">Open</span>';
            }

            if (status === 'LOCKED') {
                return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-red-50 text-red-700 border-red-200 text-[11px] font-bold uppercase">Locked</span>';
            }

            return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-gray-100 text-gray-600 border-gray-200 text-[11px] font-bold uppercase">Draft</span>';
        }

        function formatWeight(weight) {
            const value = Number(weight || 0);
            return Number.isInteger(value) ? String(value) : value.toFixed(2);
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load exam sets.', true);
                return;
            }

            exams = data.exams;
            activeTerm = data.active_term || 'Term 1';
            activeYear = Number(data.active_year || new Date().getFullYear());

            document.getElementById('active-term-label').textContent = `${activeTerm}, ${activeYear}`;

            populateYearFilter();
            populateFormYearSelect();
            applyFilters();
        }

        function populateYearFilter() {
            const years = [...new Set(exams.map(e => Number(e.academic_year)))];

            if (!years.includes(activeYear)) {
                years.push(activeYear);
            }

            years.sort((a, b) => b - a);

            const select = document.getElementById('filter-year');
            const current = select.value;

            select.innerHTML = '<option value="">All Academic Years</option>' +
                years.map(y => `<option value="${y}">${y} Academic Year</option>`).join('');

            select.value = current;
        }

        function populateFormYearSelect() {
            const select = document.getElementById('f-academic_year');
            const current = select.value;

            const baseYear = activeYear || new Date().getFullYear();
            let options = '';

            for (let y = baseYear - 2; y <= baseYear + 5; y++) {
                options += `<option value="${y}">${y} Academic Year</option>`;
            }

            select.innerHTML = options;
            select.value = current || String(baseYear);
        }

        /* ---------------------------------------------------------------
           Filtering / rendering
        --------------------------------------------------------------- */

        function applyFilters() {
            const year = document.getElementById('filter-year').value;
            const term = document.getElementById('filter-term').value;

            let list = exams.slice();

            if (year) {
                list = list.filter(e => String(e.academic_year) === String(year));
            }

            if (term) {
                list = list.filter(e => e.term === term);
            }

            renderExams(list);
        }

        function showAll() {
            document.getElementById('filter-year').value = '';
            document.getElementById('filter-term').value = '';
            applyFilters();
        }

        function renderExams(list) {
            const container = document.getElementById('exam-container');

            document.getElementById('exam-count-label').textContent =
                `${list.length} Exam Set${list.length === 1 ? '' : 's'}`;

            if (!list.length) {
                container.innerHTML = `
                    <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-xl p-10 text-center text-gray-500 text-sm">
                        No exam sets found. Click “Create Exam Set” to add one.
                    </div>
                `;
                return;
            }

            container.innerHTML = list.map(examCard).join('');
        }

        function examCard(exam) {
            const includeLabel = Number(exam.include_report) === 1
                ? 'Included'
                : 'Not Included';

            const lockLabel = exam.status === 'LOCKED' ? 'Unlock Entry' : 'Lock Entry';
            const lockClass = exam.status === 'LOCKED'
                ? 'border-emerald-200 text-emerald-700 hover:bg-emerald-50'
                : 'border-amber-200 text-amber-700 hover:bg-amber-50';

            return `
                <div class="exam-card bg-white border border-gray-200 rounded-xl p-5 shadow-sm flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="font-bold text-lg text-gray-900 leading-snug">${escapeHtml(exam.title)}</h4>
                                <p class="text-xs text-gray-500 font-mono mt-1">
                                    ${escapeHtml(exam.short_code)} • ${escapeHtml(exam.term)}, ${escapeHtml(exam.academic_year)}
                                </p>
                            </div>

                            <div class="shrink-0">
                                ${statusBadge(exam.status)}
                            </div>
                        </div>

                        <div class="mt-4 space-y-2 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Report Weight</span>
                                <span class="font-bold text-gray-800">${formatWeight(exam.report_weight)}%</span>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Report Card</span>
                                <span class="font-bold ${Number(exam.include_report) === 1 ? 'text-emerald-700' : 'text-gray-500'}">
                                    ${escapeHtml(includeLabel)}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2 pt-2">
                        <a href="marks.php?exam=${encodeURIComponent(exam.id)}" class="px-3 py-2 rounded-lg bg-primary text-white text-xs font-bold hover:bg-primary-dark transition-colors">
                            Enter Marks
                        </a>

                        <button onclick="openEditModal(${exam.id})" class="px-3 py-2 rounded-lg border border-gray-300 text-gray-700 text-xs font-bold hover:bg-gray-50 transition-colors">
                            Edit
                        </button>

                        <a href="reports.php?exam=${encodeURIComponent(exam.id)}" class="px-3 py-2 rounded-lg border border-gray-300 text-gray-700 text-xs font-bold hover:bg-gray-50 transition-colors">
                            Report Settings
                        </a>

                        <button onclick="toggleLock(${exam.id})" class="px-3 py-2 rounded-lg border ${lockClass} text-xs font-bold transition-colors">
                            ${escapeHtml(lockLabel)}
                        </button>

                        <button onclick="openDeleteModal(${exam.id})" class="px-3 py-2 rounded-lg border border-red-200 text-red-600 text-xs font-bold hover:bg-red-50 transition-colors">
                            Delete
                        </button>
                    </div>
                </div>
            `;
        }

        /* ---------------------------------------------------------------
           Add / Edit modal
        --------------------------------------------------------------- */

        function resetForm() {
            const form = document.getElementById('exam-form');
            form.reset();

            document.getElementById('exam-error').classList.add('hidden');
            document.getElementById('f-id').value = '';
            document.getElementById('f-include_report').checked = true;
        }

        function openAddModal() {
            resetForm();

            document.getElementById('exam-modal-title').innerHTML = '<i class="ri-add-line"></i> Create New Exam Set';
            document.getElementById('exam-submit').textContent = 'Save Exam Set';
            document.getElementById('f-academic_year').value = String(activeYear);
            document.getElementById('f-term').value = activeTerm;

            openModal('exam-modal');
        }

        function openEditModal(id) {
            const exam = findExam(id);
            if (!exam) return;

            resetForm();

            document.getElementById('exam-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Exam Set';
            document.getElementById('exam-submit').textContent = 'Update Exam Set';

            document.getElementById('f-id').value = exam.id;
            document.getElementById('f-title').value = exam.title || '';
            document.getElementById('f-short_code').value = exam.short_code || '';
            document.getElementById('f-term').value = exam.term || 'Term 1';
            document.getElementById('f-academic_year').value = exam.academic_year || activeYear;
            document.getElementById('f-report_weight').value = exam.report_weight ?? 0;
            document.getElementById('f-include_report').checked = Number(exam.include_report) === 1;

            openModal('exam-modal');
        }

        document.getElementById('exam-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const errorBox = document.getElementById('exam-error');
            const btn = document.getElementById('exam-submit');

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
                errorBox.textContent = data.error || 'Could not save exam set.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Exam set saved successfully.');
            closeModal('exam-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           Lock / Delete
        --------------------------------------------------------------- */

        async function toggleLock(id) {
            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('id', id);

            const data = await api('toggle_lock', { body: fd });

            if (!data.ok) {
                toast(data.error || 'Could not update exam set status.', true);
                return;
            }

            toast(data.message || 'Exam set status updated.');
            await loadData();
        }

        function openDeleteModal(id) {
            const exam = findExam(id);
            if (!exam) return;

            document.getElementById('delete-id').value = exam.id;
            document.getElementById('delete-label').textContent = exam.title;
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
                errorBox.textContent = data.error || 'Could not delete exam set.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Exam set deleted successfully.');
            closeModal('delete-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           Events / init
        --------------------------------------------------------------- */

        document.getElementById('filter-year').addEventListener('change', applyFilters);
        document.getElementById('filter-term').addEventListener('change', applyFilters);

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>