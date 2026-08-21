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

function allowed_subject_levels(): array
{
    return ['OLEVEL', 'ALEVEL', 'PRIMARY', 'NURSERY'];
}

function allowed_compulsoriness(): array
{
    return ['COMPULSORY', 'ELECTIVE', 'SUBSIDIARY'];
}

function allowed_subject_categories(): array
{
    return ['SCIENCES', 'HUMANITIES', 'LANGUAGES', 'VOCATIONAL', 'MATHEMATICS'];
}

function ensure_subject_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS subjects (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                title VARCHAR(150) NOT NULL,
                short_code VARCHAR(30) NOT NULL,
                official_code VARCHAR(60) NULL,
                academic_level VARCHAR(20) NOT NULL DEFAULT 'OLEVEL',
                compulsoriness VARCHAR(20) NOT NULL DEFAULT 'COMPULSORY',
                category VARCHAR(30) NOT NULL DEFAULT 'SCIENCES',
                number_of_papers INT UNSIGNED NOT NULL DEFAULT 1,
                max_score_marks INT UNSIGNED NOT NULL DEFAULT 100,
                description TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_subjects_user_short_code (user_id, short_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if table already exists or DDL is restricted.
    }
}

ensure_subject_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST SUBJECTS
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        try {
            $stmt = $pdo->prepare("
                SELECT
                    id,
                    title,
                    short_code,
                    official_code,
                    academic_level,
                    compulsoriness,
                    category,
                    number_of_papers,
                    max_score_marks,
                    description
                FROM subjects
                WHERE user_id = ?
                ORDER BY title ASC
            ");
            $stmt->execute([$userId]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $studentCounts = [];
            try {
                $countStmt = $pdo->prepare("
                    SELECT subject_id, COUNT(*) AS total
                    FROM subject_enrollments
                    WHERE user_id = ?
                    GROUP BY subject_id
                ");
                $countStmt->execute([$userId]);

                while ($row = $countStmt->fetch(PDO::FETCH_ASSOC)) {
                    $studentCounts[(int) $row['subject_id']] = (int) $row['total'];
                }
            } catch (PDOException $e) {
                // No enrollment table yet; counts remain zero.
            }

            foreach ($subjects as &$subject) {
                $subject['student_count'] = $studentCounts[(int) $subject['id']] ?? 0;
            }
            unset($subject);

            $lastStmt = $pdo->prepare("
                SELECT max_score_marks
                FROM subjects
                WHERE user_id = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $lastStmt->execute([$userId]);
            $lastMax = $lastStmt->fetchColumn();

            json_out([
                'ok' => true,
                'subjects' => $subjects,
                'defaults' => [
                    'number_of_papers' => 1,
                    'max_score_marks' => $lastMax !== false ? (int) $lastMax : 100,
                ],
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load subjects.'], 500);
        }
    }

    /* ---------------------------------------------------------------------
       GET ONE SUBJECT
    --------------------------------------------------------------------- */
    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM subjects
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);
            $subject = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$subject) {
                json_out(['ok' => false, 'error' => 'Subject not found.'], 404);
            }

            $studentCount = 0;
            try {
                $countStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM subject_enrollments
                    WHERE user_id = ? AND subject_id = ?
                ");
                $countStmt->execute([$userId, $id]);
                $studentCount = (int) $countStmt->fetchColumn();
            } catch (PDOException $e) {
                $studentCount = 0;
            }

            $subject['student_count'] = $studentCount;

            json_out(['ok' => true, 'subject' => $subject]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load subject.'], 500);
        }
    }

    /* ---------------------------------------------------------------------
       CREATE / UPDATE SUBJECT
    --------------------------------------------------------------------- */
    if (($action === 'create' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $title = str_field($_POST, 'title');
        $shortCode = strtoupper(str_field($_POST, 'short_code'));
        $officialCode = str_field($_POST, 'official_code') !== '' ? str_field($_POST, 'official_code') : null;
        $academicLevel = strtoupper(str_field($_POST, 'academic_level'));
        $compulsoriness = strtoupper(str_field($_POST, 'compulsoriness'));
        $category = strtoupper(str_field($_POST, 'category'));
        $description = str_field($_POST, 'description') !== '' ? str_field($_POST, 'description') : null;

        $numberOfPapers = filter_var($_POST['number_of_papers'] ?? 1, FILTER_VALIDATE_INT);
        $maxScoreMarks = filter_var($_POST['max_score_marks'] ?? 100, FILTER_VALIDATE_INT);

        if ($numberOfPapers === false || $numberOfPapers < 1) {
            $numberOfPapers = 1;
        }

        if ($maxScoreMarks === false || $maxScoreMarks < 1) {
            $maxScoreMarks = 100;
        }

        $errors = [];

        if ($title === '') {
            $errors[] = 'Subject title is required.';
        }

        if ($shortCode === '') {
            $errors[] = 'Short code is required.';
        }

        if (!in_array($academicLevel, allowed_subject_levels(), true)) {
            $errors[] = 'Please select a valid academic level.';
        }

        if (!in_array($compulsoriness, allowed_compulsoriness(), true)) {
            $errors[] = 'Please select a valid compulsoriness option.';
        }

        if (!in_array($category, allowed_subject_categories(), true)) {
            $errors[] = 'Please select a valid subject category.';
        }

        if ($errors) {
            json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
        }

        if ($action === 'update') {
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Missing subject id.'], 422);
            }

            $own = $pdo->prepare("SELECT id FROM subjects WHERE id = ? AND user_id = ?");
            $own->execute([$id, $userId]);

            if (!$own->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'Subject not found.'], 404);
            }
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO subjects (
                        user_id,
                        title,
                        short_code,
                        official_code,
                        academic_level,
                        compulsoriness,
                        category,
                        number_of_papers,
                        max_score_marks,
                        description
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $title,
                    $shortCode,
                    $officialCode,
                    $academicLevel,
                    $compulsoriness,
                    $category,
                    $numberOfPapers,
                    $maxScoreMarks,
                    $description,
                ]);

                json_out([
                    'ok' => true,
                    'message' => 'Subject created successfully.',
                    'subject_id' => (int) $pdo->lastInsertId(),
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE subjects SET
                        title = ?,
                        short_code = ?,
                        official_code = ?,
                        academic_level = ?,
                        compulsoriness = ?,
                        category = ?,
                        number_of_papers = ?,
                        max_score_marks = ?,
                        description = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $title,
                    $shortCode,
                    $officialCode,
                    $academicLevel,
                    $compulsoriness,
                    $category,
                    $numberOfPapers,
                    $maxScoreMarks,
                    $description,
                    $id,
                    $userId,
                ]);

                json_out(['ok' => true, 'message' => 'Subject updated successfully.']);
            }
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That short code already exists.'
                : 'Could not save the subject.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE SUBJECT
    --------------------------------------------------------------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid subject.'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM subjects WHERE id = ? AND user_id = ?");
        $check->execute([$id, $userId]);

        if (!$check->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Subject not found.'], 404);
        }

        try {
            $pdo->beginTransaction();

            try {
                $deleteEnrollments = $pdo->prepare("
                    DELETE FROM subject_enrollments
                    WHERE subject_id = ? AND user_id = ?
                ");
                $deleteEnrollments->execute([$id, $userId]);
            } catch (PDOException $e) {
                // Enrollment table may not exist yet.
            }

            $stmt = $pdo->prepare("
                DELETE FROM subjects
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);

            $pdo->commit();

            json_out(['ok' => true, 'message' => 'Subject deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not delete the subject.'], 422);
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
    <title>School Loft - Academic Subjects</title>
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

        .subject-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .subject-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px -8px rgba(13, 148, 136, 0.25);
            border-color: rgba(13, 148, 136, 0.35);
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
                    <span class="text-primary opacity-100">Academic</span> Subjects
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage curriculum offerings, subject requirements, and student enrollments</p>
            </div>

            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="openAddSubjectModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Add New Subject
                </button>
            </div>
        </div>

        <!-- Academics Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="academics.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
            <a href="classes.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Classes</a>
            <a href="subjects.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Subjects</a>
            <a href="exams.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Examinations</a>
            <a href="marks.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Marks Entries</a>
            <a href="reports.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Report Cards</a>
            <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
        </nav>

        <!-- Subjects Container -->
        <div id="subjects-container" class="space-y-6 animate-fade-in-up">
            Loading subjects&hellip;
        </div>
    </main>

    <!-- Modal: Add / Edit Subject -->
    <div id="subject-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2" id="subject-modal-title">
                    <i class="ri-add-line"></i> Add New Subject
                </h3>
                <button type="button" onclick="closeModal('subject-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="subject-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="f-id" value="">

                <div id="subject-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Subject Title *</label>
                        <input type="text" name="title" id="f-title" required class="form-input" placeholder="e.g. Mathematics">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Short Code *</label>
                        <input type="text" name="short_code" id="f-short_code" required class="form-input uppercase font-mono" placeholder="e.g. MTC">
                    </div>

                    <div class="form-group">
                        <label class="form-label">UNEB / Official Code</label>
                        <input type="text" name="official_code" id="f-official_code" class="form-input font-mono" placeholder="e.g. 456/1">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Academic Level *</label>
                        <select name="academic_level" id="f-academic_level" required class="form-input">
                            <option value="">Select Academic Level...</option>
                            <option value="OLEVEL">O-Level (Lower Secondary)</option>
                            <option value="ALEVEL">A-Level (Upper Secondary)</option>
                            <option value="PRIMARY">Primary</option>
                            <option value="NURSERY">Nursery</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Compulsoriness *</label>
                        <select name="compulsoriness" id="f-compulsoriness" required class="form-input">
                            <option value="">Select Compulsoriness...</option>
                            <option value="COMPULSORY">Compulsory (Core)</option>
                            <option value="ELECTIVE">Elective / Optional</option>
                            <option value="SUBSIDIARY">Subsidiary</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Subject Category *</label>
                        <select name="category" id="f-category" required class="form-input">
                            <option value="">Select Category...</option>
                            <option value="SCIENCES">Sciences</option>
                            <option value="HUMANITIES">Humanities &amp; Social Sciences</option>
                            <option value="LANGUAGES">Languages</option>
                            <option value="VOCATIONAL">Vocational / Practical</option>
                            <option value="MATHEMATICS">Mathematics</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Number of Papers *</label>
                        <input type="number" name="number_of_papers" id="f-number_of_papers" min="1" value="1" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Maximum Score Marks *</label>
                        <input type="number" name="max_score_marks" id="f-max_score_marks" min="1" value="100" required class="form-input">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Description / Syllabus Notes</label>
                        <textarea name="description" id="f-description" rows="3" class="form-input" placeholder="Optional syllabus outline, prerequisites, or notes..."></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100 mt-2">
                    <button type="button" onclick="closeModal('subject-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="subject-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Subject</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Delete Subject -->
    <div id="delete-subject-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-red-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-delete-bin-line"></i> Confirm Subject Deletion
                </h3>
                <button type="button" onclick="closeModal('delete-subject-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="delete-subject-form" class="p-6">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="delete-subject-id" value="">

                <div id="delete-subject-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <p class="text-sm text-gray-600">
                    Are you sure you want to delete
                    <span id="delete-subject-label" class="font-bold text-gray-900"></span>?
                    Marks entered for this subject will be unlinked.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-subject-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-subject-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete Subject</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let subjects = [];
        let defaults = {
            number_of_papers: 1,
            max_score_marks: 100
        };

        const LEVEL_ORDER = ['OLEVEL', 'ALEVEL', 'PRIMARY', 'NURSERY'];

        const LEVEL_META = {
            OLEVEL: {
                label: 'O-Level',
                subtitle: 'Lower Secondary Subjects'
            },
            ALEVEL: {
                label: 'A-Level',
                subtitle: 'Upper Secondary Principal & Subsidiary Subjects'
            },
            PRIMARY: {
                label: 'Primary',
                subtitle: 'Primary Subjects'
            },
            NURSERY: {
                label: 'Nursery',
                subtitle: 'Nursery Subjects'
            }
        };

        const CATEGORY_LABELS = {
            SCIENCES: 'Sciences',
            HUMANITIES: 'Humanities & Social Sciences',
            LANGUAGES: 'Languages',
            VOCATIONAL: 'Vocational / Practical',
            MATHEMATICS: 'Mathematics'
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

        function levelLabel(level) {
            return LEVEL_META[level]?.label || level;
        }

        function levelSubtitle(level) {
            return LEVEL_META[level]?.subtitle || '';
        }

        function categoryLabel(category) {
            return CATEGORY_LABELS[category] || category;
        }

        function compulsorinessLabel(subject) {
            if (subject.academic_level === 'ALEVEL' && subject.compulsoriness === 'ELECTIVE') {
                return 'Principal Elective';
            }

            if (subject.compulsoriness === 'COMPULSORY') return 'Compulsory';
            if (subject.compulsoriness === 'ELECTIVE') return 'Elective';
            if (subject.compulsoriness === 'SUBSIDIARY') return 'Subsidiary';

            return subject.compulsoriness;
        }

        function compulsorinessBadgeClass(compulsoriness) {
            if (compulsoriness === 'ELECTIVE') {
                return 'bg-blue-50 text-blue-700 border-blue-200';
            }

            if (compulsoriness === 'SUBSIDIARY') {
                return 'bg-purple-50 text-purple-700 border-purple-200';
            }

            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        }

        function findSubject(id) {
            return subjects.find(s => String(s.id) === String(id));
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load subjects.', true);
                return;
            }

            subjects = data.subjects;
            defaults = data.defaults || defaults;

            renderSubjects();
        }

        /* ---------------------------------------------------------------
           Rendering
        --------------------------------------------------------------- */

        function renderSubjects() {
            const container = document.getElementById('subjects-container');

            if (!subjects.length) {
                container.innerHTML = `
                    <div class="bg-white border border-dashed border-gray-300 rounded-lg p-10 text-center text-gray-500 text-sm">
                        No subjects yet. Click “Add New Subject” to create your first subject.
                    </div>
                `;
                return;
            }

            const groups = LEVEL_ORDER
                .map(level => ({
                    level,
                    items: subjects.filter(s => s.academic_level === level)
                }))
                .filter(group => group.items.length > 0);

            container.innerHTML = groups.map(groupSection).join('');
        }

        function groupSection(group) {
            return `
                <section class="bg-white rounded-lg border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200 bg-gray-50 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-bold text-xl text-gray-800">${escapeHtml(levelLabel(group.level))}</h3>
                            <p class="text-xs font-bold uppercase text-primary mt-0.5">${escapeHtml(levelSubtitle(group.level))}</p>
                        </div>

                        <div class="text-xs font-bold text-gray-500">
                            (${group.items.length} Active Subject${group.items.length === 1 ? '' : 's'})
                        </div>
                    </div>

                    <div class="p-5 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        ${group.items.map(subjectCard).join('')}
                    </div>
                </section>
            `;
        }

        function subjectCard(s) {
            const studentCount = Number(s.student_count || 0);
            const papers = Number(s.number_of_papers || 1);
            const officialCode = s.official_code || s.short_code;

            return `
                <div class="subject-card border border-gray-200 rounded-lg p-4 bg-white shadow-sm flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="font-bold text-gray-800 leading-snug">${escapeHtml(s.title)}</h4>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <span class="px-2 py-1 rounded bg-teal-50 text-primary border border-teal-200 text-[10px] font-black uppercase">
                                        ${escapeHtml(s.short_code)}
                                    </span>

                                    <span class="px-2 py-1 rounded-full border text-[10px] font-bold uppercase ${compulsorinessBadgeClass(s.compulsoriness)}">
                                        ${escapeHtml(compulsorinessLabel(s))}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <p class="text-xs text-gray-500 mt-3">
                            Code: ${escapeHtml(officialCode)} • ${escapeHtml(categoryLabel(s.category))}
                        </p>

                        <div class="flex flex-wrap gap-2 mt-3 text-[11px] font-bold text-gray-600">
                            <span class="px-2 py-1 rounded border border-gray-200 bg-gray-50">Papers ${papers}</span>
                            <span class="px-2 py-1 rounded border border-gray-200 bg-gray-50">Students ${studentCount}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2 text-xs">
                        <a href="roster.php?subject=${encodeURIComponent(s.id)}" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                            View Enrolled Students (${studentCount})
                        </a>

                        <button type="button" onclick="openEditSubjectModal(${s.id})" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                            Edit Subject
                        </button>

                        <button type="button" onclick="openDeleteSubjectModal(${s.id})" class="px-2.5 py-1.5 rounded border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                            Delete Subject
                        </button>
                    </div>
                </div>
            `;
        }

        /* ---------------------------------------------------------------
           Modal logic
        --------------------------------------------------------------- */

        function openAddSubjectModal() {
            const form = document.getElementById('subject-form');
            form.reset();

            document.getElementById('subject-error').classList.add('hidden');
            document.getElementById('f-id').value = '';
            document.getElementById('subject-modal-title').innerHTML = '<i class="ri-add-line"></i> Add New Subject';
            document.getElementById('subject-submit').textContent = 'Save Subject';

            document.getElementById('f-academic_level').value = 'OLEVEL';
            document.getElementById('f-compulsoriness').value = 'COMPULSORY';
            document.getElementById('f-category').value = 'SCIENCES';
            document.getElementById('f-number_of_papers').value = Number(defaults.number_of_papers || 1);
            document.getElementById('f-max_score_marks').value = Number(defaults.max_score_marks || 100);

            openModal('subject-modal');
        }

        function openEditSubjectModal(id) {
            const subject = findSubject(id);
            if (!subject) return;

            const form = document.getElementById('subject-form');
            form.reset();

            document.getElementById('subject-error').classList.add('hidden');
            document.getElementById('subject-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Subject Details';
            document.getElementById('subject-submit').textContent = 'Update Subject';

            document.getElementById('f-id').value = subject.id;
            document.getElementById('f-title').value = subject.title || '';
            document.getElementById('f-short_code').value = subject.short_code || '';
            document.getElementById('f-official_code').value = subject.official_code || '';
            document.getElementById('f-academic_level').value = subject.academic_level || 'OLEVEL';
            document.getElementById('f-compulsoriness').value = subject.compulsoriness || 'COMPULSORY';
            document.getElementById('f-category').value = subject.category || 'SCIENCES';
            document.getElementById('f-number_of_papers').value = Number(subject.number_of_papers || 1);
            document.getElementById('f-max_score_marks').value = Number(subject.max_score_marks || 100);
            document.getElementById('f-description').value = subject.description || '';

            openModal('subject-modal');
        }

        function openDeleteSubjectModal(id) {
            const subject = findSubject(id);
            if (!subject) return;

            document.getElementById('delete-subject-id').value = subject.id;
            document.getElementById('delete-subject-label').textContent = subject.title;
            document.getElementById('delete-subject-error').classList.add('hidden');

            openModal('delete-subject-modal');
        }

        /* ---------------------------------------------------------------
           Form submissions
        --------------------------------------------------------------- */

        document.getElementById('subject-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const id = document.getElementById('f-id').value;
            const action = id ? 'update' : 'create';

            const data = await postForm(
                action,
                form,
                'subject-error',
                'subject-submit'
            );

            if (data) {
                toast(data.message || 'Subject saved successfully.');
                closeModal('subject-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('delete-subject-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;

            const data = await postForm(
                'delete',
                form,
                'delete-subject-error',
                'delete-subject-submit'
            );

            if (data) {
                toast(data.message || 'Subject deleted successfully.');
                closeModal('delete-subject-modal');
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