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

function get_profile(PDO $pdo, int $userId): array
{
    $profile = [
        'school_name' => 'School Loft Academy',
        'academic_year' => (int) date('Y'),
        'active_term' => 'Term 1',
        'school_badge' => '../global/logo32.png',
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT school_name, academic_year, active_term, school_badge
            FROM school_profile
            WHERE user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $profile = array_merge($profile, array_filter($row, fn($v) => $v !== null && $v !== ''));
        }
    } catch (PDOException $e) {
        // Defaults.
    }

    return $profile;
}

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action === 'summary') {
    $profile = get_profile($pdo, $userId);

    $stats = [
        'classes_total' => 0,
        'streams_total' => 0,
        'subjects_total' => 0,
        'exam_sets_total' => 0,
        'students_total' => 0,
        'marks_total' => 0,
        'marks_students' => 0,
        'marks_subjects' => 0,
        'grading_configured_levels' => 0,
        'class_timetables_total' => 0,
        'class_timetables_published' => 0,
        'exam_timetables_total' => 0,
        'exam_timetables_published' => 0,
    ];

    $levels = ['NURSERY', 'PRIMARY', 'OLEVEL', 'ALEVEL'];

    $classesByLevel = array_fill_keys($levels, 0);
    $subjectsByLevel = array_fill_keys($levels, 0);

    /* Classes */
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE user_id = ?");
        $stmt->execute([$userId]);
        $stats['classes_total'] = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        // Ignore.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT academic_level, COUNT(*) AS cnt
            FROM classes
            WHERE user_id = ?
            GROUP BY academic_level
        ");
        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $level = strtoupper((string) $row['academic_level']);
            if (isset($classesByLevel[$level])) {
                $classesByLevel[$level] = (int) $row['cnt'];
            }
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    /* Streams */
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_streams WHERE user_id = ?");
        $stmt->execute([$userId]);
        $stats['streams_total'] = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        // Ignore.
    }

    /* Subjects */
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM subjects WHERE user_id = ?");
        $stmt->execute([$userId]);
        $stats['subjects_total'] = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        // Ignore.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT academic_level, COUNT(*) AS cnt
            FROM subjects
            WHERE user_id = ?
            GROUP BY academic_level
        ");
        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $level = strtoupper((string) $row['academic_level']);
            if (isset($subjectsByLevel[$level])) {
                $subjectsByLevel[$level] = (int) $row['cnt'];
            }
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    /* Students */
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM students
            WHERE user_id = ?
              AND enrollment_status = 'ACTIVE'
        ");
        $stmt->execute([$userId]);
        $stats['students_total'] = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        // Ignore.
    }

    /* Exam sets */
    $examSets = [];

    try {
        $stmt = $pdo->prepare("
            SELECT id, title, short_code, term, academic_year, report_weight, status
            FROM exam_sets
            WHERE user_id = ?
            ORDER BY academic_year DESC, term ASC, id DESC
            LIMIT 12
        ");
        $stmt->execute([$userId]);
        $examSets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, term, academic_year, report_weight
                FROM exam_sets
                WHERE user_id = ?
                ORDER BY academic_year DESC, term ASC, id DESC
                LIMIT 12
            ");
            $stmt->execute([$userId]);
            $examSets = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($examSets as &$exam) {
                $exam['status'] = null;
            }
            unset($exam);
        } catch (PDOException $e2) {
            $examSets = [];
        }
    }

    $stats['exam_sets_total'] = count($examSets);

    /* Marks progress */
    $marksMap = [];

    try {
        $stmt = $pdo->prepare("
            SELECT exam_set_id,
                   COUNT(*) AS entries,
                   COUNT(DISTINCT student_id) AS students,
                   COUNT(DISTINCT subject_id) AS subjects
            FROM marks
            WHERE user_id = ?
            GROUP BY exam_set_id
        ");
        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $marksMap[(int) $row['exam_set_id']] = [
                'entries' => (int) $row['entries'],
                'students' => (int) $row['students'],
                'subjects' => (int) $row['subjects'],
            ];

            $stats['marks_total'] += (int) $row['entries'];
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT student_id) AS students,
                   COUNT(DISTINCT subject_id) AS subjects
            FROM marks
            WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $stats['marks_students'] = (int) $row['students'];
            $stats['marks_subjects'] = (int) $row['subjects'];
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    foreach ($examSets as &$exam) {
        $examId = (int) $exam['id'];
        $exam['entries'] = $marksMap[$examId]['entries'] ?? 0;
        $exam['students'] = $marksMap[$examId]['students'] ?? 0;
        $exam['subjects'] = $marksMap[$examId]['subjects'] ?? 0;
    }
    unset($exam);

    /* Grading */
    $grading = [
        'bands_by_level' => array_fill_keys($levels, 0),
        'schemes_by_level' => array_fill_keys($levels, 0),
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT academic_level, COUNT(*) AS bands
            FROM grade_bands
            WHERE user_id = ?
            GROUP BY academic_level
        ");
        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $level = strtoupper((string) $row['academic_level']);
            if (isset($grading['bands_by_level'][$level])) {
                $grading['bands_by_level'][$level] = (int) $row['bands'];
            }
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT academic_level, COUNT(*) AS schemes
            FROM grading_schemes
            WHERE user_id = ?
            GROUP BY academic_level
        ");
        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $level = strtoupper((string) $row['academic_level']);
            if (isset($grading['schemes_by_level'][$level])) {
                $grading['schemes_by_level'][$level] = (int) $row['schemes'];
            }
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    foreach ($levels as $level) {
        if ($grading['bands_by_level'][$level] > 0) {
            $stats['grading_configured_levels']++;
        }
    }

    /* Timetables */
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN status = 'PUBLISHED' THEN 1 ELSE 0 END) AS published
            FROM timetables
            WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $stats['class_timetables_total'] = (int) $row['total'];
            $stats['class_timetables_published'] = (int) $row['published'];
        }
    } catch (PDOException $e) {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM timetables WHERE user_id = ?");
            $stmt->execute([$userId]);
            $stats['class_timetables_total'] = (int) $stmt->fetchColumn();
        } catch (PDOException $e2) {
            // Ignore.
        }
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS total,
                   SUM(CASE WHEN status = 'PUBLISHED' THEN 1 ELSE 0 END) AS published
            FROM exam_timetables
            WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $stats['exam_timetables_total'] = (int) $row['total'];
            $stats['exam_timetables_published'] = (int) $row['published'];
        }
    } catch (PDOException $e) {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM exam_timetables WHERE user_id = ?");
            $stmt->execute([$userId]);
            $stats['exam_timetables_total'] = (int) $stmt->fetchColumn();
        } catch (PDOException $e2) {
            // Ignore.
        }
    }

    /* Recent classes / subjects */
    $recentClasses = [];
    $recentSubjects = [];

    try {
        $stmt = $pdo->prepare("
            SELECT id, name, academic_level
            FROM classes
            WHERE user_id = ?
            ORDER BY id DESC
            LIMIT 5
        ");
        $stmt->execute([$userId]);
        $recentClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Ignore.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id, title, short_code, academic_level, compulsoriness
            FROM subjects
            WHERE user_id = ?
            ORDER BY id DESC
            LIMIT 5
        ");
        $stmt->execute([$userId]);
        $recentSubjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Ignore.
    }

    json_out([
        'ok' => true,
        'profile' => $profile,
        'stats' => $stats,
        'classes_by_level' => $classesByLevel,
        'subjects_by_level' => $subjectsByLevel,
        'exam_sets' => $examSets,
        'grading' => $grading,
        'recent_classes' => $recentClasses,
        'recent_subjects' => $recentSubjects,
    ]);
}

if ($action !== null) {
    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Academics Overview</title>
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
            from { opacity: 0; transform: translateY(24px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .animate-fade-in-up {
            animation: fadeInUp 0.65s ease-out forwards;
        }

        .animate-fade-in {
            animation: fadeIn 0.65s ease-out forwards;
        }

        .dashboard-card {
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .dashboard-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 20px -5px rgba(13, 148, 136, 0.15), 0 4px 6px -2px rgba(0,0,0,0.05);
        }

        .stat-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }

        .panel-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
            overflow: hidden;
        }

        .panel-header {
            background: #f9fafb;
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #e5e7eb;
            font-size: 0.75rem;
            font-weight: 800;
            text-transform: uppercase;
            color: #374151;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-6 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Academics</span> Overview
                </h2>
                <p class="text-sm text-gray-500 mt-1">Monitor classes, subjects, examinations, marks entry, grading, and academic schedules</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start xl:self-auto">
                <div class="bg-teal-50 border border-teal-200 rounded-lg px-3 py-1.5 text-right hidden sm:block">
                    <div class="text-[10px] font-bold uppercase text-primary tracking-wider">Active Period</div>
                    <div class="text-xs font-black text-gray-800" id="active-period">Loading...</div>
                </div>

                <a href="classes.php" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-stack-line text-base text-gray-500"></i> Classes
                </a>

                <a href="subjects.php" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-book-2-line text-base text-gray-500"></i> Subjects
                </a>

                <a href="exams.php" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-file-list-3-line text-lg"></i> Exam Sets
                </a>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="academics.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Overview</a>
            <a href="classes.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Classes</a>
            <a href="subjects.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Subjects</a>
            <a href="exams.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Examinations</a>
            <a href="marks.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Marks Entries</a>
            <a href="reports.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Report Cards</a>
            <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
        </nav>

        <!-- Metrics -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Classes</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-classes">0</div>
                    <div class="text-[10px] text-gray-500 font-medium mt-0.5" id="stat-streams">0 streams</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-teal-50 text-primary flex items-center justify-center text-xl shrink-0">
                    <i class="ri-stack-line"></i>
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Subjects</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-subjects">0</div>
                    <div class="text-[10px] text-gray-500 font-medium mt-0.5">Curriculum offerings</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-xl shrink-0">
                    <i class="ri-book-2-line"></i>
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Exam Sets</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-exams">0</div>
                    <div class="text-[10px] text-gray-500 font-medium mt-0.5" id="stat-marks">0 marks entries</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center text-xl shrink-0">
                    <i class="ri-file-list-3-line"></i>
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Active Students</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-students">0</div>
                    <div class="text-[10px] text-gray-500 font-medium mt-0.5">Currently enrolled</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shrink-0">
                    <i class="ri-user-6-line"></i>
                </div>
            </div>
        </div>

        <!-- Quick Modules -->
        <div class="mb-6 animate-fade-in-up">
            <h3 class="text-xs font-bold uppercase text-gray-400 tracking-wider mb-4 flex items-center gap-2">
                <i class="ri-apps-2-line text-primary"></i> Academic Modules
            </h3>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7 gap-4">
                <a href="classes.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-stack-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Classes & Streams</h4>
                </a>

                <a href="subjects.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-book-2-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Subjects</h4>
                </a>

                <a href="exams.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-file-list-3-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Examinations</h4>
                </a>

                <a href="marks.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-edit-box-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Marks Entries</h4>
                </a>

                <a href="reports.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-file-paper-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Report Cards</h4>
                </a>

                <a href="grading.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-600 group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-bar-chart-box-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Grading</h4>
                </a>

                <a href="promotion.php" class="dashboard-card bg-white border border-gray-200 hover:border-primary rounded-xl p-4 flex flex-col items-center text-center group">
                    <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-2xl mb-2 shadow-sm">
                        <i class="ri-arrow-up-circle-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-sm">Promotions</h4>
                </a>
            </div>
        </div>

        <!-- Main Panels -->
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Left Column -->
            <div class="xl:col-span-2 space-y-6">
                <!-- Exam Sets & Marks Progress -->
                <div class="panel-card animate-fade-in-up">
                    <div class="panel-header">
                        <span class="flex items-center gap-1.5">
                            <i class="ri-file-list-3-line text-primary"></i> Exam Sets & Marks Entry Progress
                        </span>
                        <a href="exams.php" class="text-[10px] font-bold text-primary hover:underline">Manage Exam Sets</a>
                    </div>

                    <div id="exam-sets-panel" class="p-4">
                        <div class="py-8 text-center text-gray-400 text-sm">Loading exam sets...</div>
                    </div>
                </div>

                <!-- Recent Classes & Subjects -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 animate-fade-in-up">
                    <div class="panel-card">
                        <div class="panel-header">
                            <span class="flex items-center gap-1.5">
                                <i class="ri-stack-line text-primary"></i> Recent Classes
                            </span>
                            <a href="classes.php" class="text-[10px] font-bold text-primary hover:underline">View All</a>
                        </div>

                        <div id="recent-classes" class="p-4">
                            <div class="py-8 text-center text-gray-400 text-sm">Loading recent classes...</div>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <span class="flex items-center gap-1.5">
                                <i class="ri-book-2-line text-primary"></i> Recent Subjects
                            </span>
                            <a href="subjects.php" class="text-[10px] font-bold text-primary hover:underline">View All</a>
                        </div>

                        <div id="recent-subjects" class="p-4">
                            <div class="py-8 text-center text-gray-400 text-sm">Loading recent subjects...</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column -->
            <div class="space-y-6">
                <!-- Class Distribution -->
                <div class="panel-card animate-fade-in-up">
                    <div class="panel-header">
                        <span class="flex items-center gap-1.5">
                            <i class="ri-pie-chart-2-line text-primary"></i> Classes by Level
                        </span>
                    </div>
                    <div id="class-distribution" class="p-4">
                        <div class="py-8 text-center text-gray-400 text-sm">Loading distribution...</div>
                    </div>
                </div>

                <!-- Subject Distribution -->
                <div class="panel-card animate-fade-in-up">
                    <div class="panel-header">
                        <span class="flex items-center gap-1.5">
                            <i class="ri-bookmark-3-line text-primary"></i> Subjects by Level
                        </span>
                    </div>
                    <div id="subject-distribution" class="p-4">
                        <div class="py-8 text-center text-gray-400 text-sm">Loading distribution...</div>
                    </div>
                </div>

                <!-- Grading Configuration -->
                <div class="panel-card animate-fade-in-up">
                    <div class="panel-header">
                        <span class="flex items-center gap-1.5">
                            <i class="ri-bar-chart-box-line text-primary"></i> Grading Configuration
                        </span>
                        <a href="grading.php" class="text-[10px] font-bold text-primary hover:underline">Configure</a>
                    </div>
                    <div id="grading-status" class="p-4">
                        <div class="py-8 text-center text-gray-400 text-sm">Loading grading status...</div>
                    </div>
                </div>

                <!-- Timetable Status -->
                <div class="panel-card animate-fade-in-up">
                    <div class="panel-header">
                        <span class="flex items-center gap-1.5">
                            <i class="ri-calendar-todo-line text-primary"></i> Timetable Status
                        </span>
                        <a href="schedule_dashboard.php" class="text-[10px] font-bold text-primary hover:underline">Schedule Dashboard</a>
                    </div>
                    <div id="timetable-status" class="p-4">
                        <div class="py-8 text-center text-gray-400 text-sm">Loading timetable status...</div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const LEVEL_ORDER = ['NURSERY', 'PRIMARY', 'OLEVEL', 'ALEVEL'];

        const LEVEL_LABELS = {
            NURSERY: 'Nursery',
            PRIMARY: 'Primary',
            OLEVEL: 'O-Level',
            ALEVEL: 'A-Level'
        };

        const LEVEL_COLORS = {
            NURSERY: 'bg-purple-500',
            PRIMARY: 'bg-blue-500',
            OLEVEL: 'bg-teal-500',
            ALEVEL: 'bg-indigo-500'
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

        async function api(action) {
            const url = `?action=${encodeURIComponent(action)}`;

            try {
                const res = await fetch(url, { method: 'GET' });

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

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadSummary() {
            const data = await api('summary');

            if (!data.ok) {
                console.error(data.error || 'Could not load academics summary.');
                return;
            }

            renderHeader(data.profile);
            renderStats(data.stats);
            renderExamSets(data.exam_sets || []);
            renderDistribution('class-distribution', data.classes_by_level || {}, data.stats.classes_total || 0);
            renderDistribution('subject-distribution', data.subjects_by_level || {}, data.stats.subjects_total || 0);
            renderGrading(data.grading || {});
            renderTimetableStatus(data.stats);
            renderRecentClasses(data.recent_classes || []);
            renderRecentSubjects(data.recent_subjects || []);
        }

        function renderHeader(profile) {
            document.getElementById('active-period').textContent =
                `${profile.active_term || 'Term 1'}, ${profile.academic_year || new Date().getFullYear()}`;
        }

        function renderStats(stats) {
            document.getElementById('stat-classes').textContent = stats.classes_total || 0;
            document.getElementById('stat-streams').textContent = `${stats.streams_total || 0} streams`;
            document.getElementById('stat-subjects').textContent = stats.subjects_total || 0;
            document.getElementById('stat-exams').textContent = stats.exam_sets_total || 0;
            document.getElementById('stat-marks').textContent = `${stats.marks_total || 0} marks entries`;
            document.getElementById('stat-students').textContent = stats.students_total || 0;
        }

        /* ---------------------------------------------------------------
           Exam sets panel
        --------------------------------------------------------------- */

        function renderExamSets(examSets) {
            const container = document.getElementById('exam-sets-panel');

            if (!examSets.length) {
                container.innerHTML = `
                    <div class="py-8 text-center text-gray-400 text-sm">
                        No exam sets configured yet.
                        <a href="exams.php" class="text-primary font-bold hover:underline">Create your first exam set</a>.
                    </div>
                `;
                return;
            }

            container.innerHTML = `
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                                <th class="py-2.5 px-3">Exam Set</th>
                                <th class="py-2.5 px-3">Term / Year</th>
                                <th class="py-2.5 px-3 text-center">Weight</th>
                                <th class="py-2.5 px-3 text-center">Marks Entries</th>
                                <th class="py-2.5 px-3 text-center">Students</th>
                                <th class="py-2.5 px-3 text-center">Subjects</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-gray-700">
                            ${examSets.map(exam => {
                                const statusBadge = exam.status
                                    ? `<span class="ml-2 text-[10px] font-bold px-2 py-0.5 rounded-full ${exam.status === 'PUBLISHED' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'}">${escapeHtml(exam.status)}</span>`
                                    : '';

                                return `
                                    <tr class="hover:bg-teal-50/40 transition-colors">
                                        <td class="py-3 px-3">
                                            <div class="font-bold text-gray-900">${escapeHtml(exam.title)}</div>
                                            <div class="text-xs font-mono text-gray-400">${escapeHtml(exam.short_code || '')}${statusBadge}</div>
                                        </td>
                                        <td class="py-3 px-3 text-xs font-semibold text-gray-600">
                                            ${escapeHtml(exam.term || '')} ${escapeHtml(String(exam.academic_year || ''))}
                                        </td>
                                        <td class="py-3 px-3 text-center font-bold text-primary">
                                            ${Number(exam.report_weight || 0)}%
                                        </td>
                                        <td class="py-3 px-3 text-center font-semibold">${Number(exam.entries || 0)}</td>
                                        <td class="py-3 px-3 text-center font-semibold">${Number(exam.students || 0)}</td>
                                        <td class="py-3 px-3 text-center font-semibold">${Number(exam.subjects || 0)}</td>
                                        <td class="py-3 px-3 text-right">
                                            <div class="flex items-center justify-end gap-1.5">
                                                <a href="marks.php?exam=${exam.id}" class="p-1.5 text-gray-600 hover:text-primary hover:bg-gray-100 rounded" title="Enter Marks">
                                                    <i class="ri-edit-box-line text-lg"></i>
                                                </a>
                                                <a href="reports.php?exam=${exam.id}" class="p-1.5 text-gray-600 hover:text-teal-700 hover:bg-gray-100 rounded" title="Report Settings">
                                                    <i class="ri-file-paper-line text-lg"></i>
                                                </a>
                                                <a href="exams.php" class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded" title="Manage Exam Set">
                                                    <i class="ri-settings-3-line text-lg"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                `;
                            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        /* ---------------------------------------------------------------
           Distribution panels
        --------------------------------------------------------------- */

        function renderDistribution(containerId, distribution, total) {
            const container = document.getElementById(containerId);

            if (!total) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No records yet.</div>';
                return;
            }

            container.innerHTML = LEVEL_ORDER.map(level => {
                const count = Number(distribution[level] || 0);
                const percent = total > 0 ? Math.round((count / total) * 100) : 0;

                return `
                    <div class="mb-3 last:mb-0">
                        <div class="flex items-center justify-between text-xs font-semibold text-gray-600 mb-1">
                            <span>${LEVEL_LABELS[level]}</span>
                            <span>${count}</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-2 rounded-full ${LEVEL_COLORS[level]}" style="width:${percent}%"></div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Grading panel
        --------------------------------------------------------------- */

        function renderGrading(grading) {
            const container = document.getElementById('grading-status');
            const bands = grading.bands_by_level || {};

            container.innerHTML = LEVEL_ORDER.map(level => {
                const bandCount = Number(bands[level] || 0);
                const configured = bandCount > 0;

                return `
                    <div class="flex items-center justify-between border-b border-gray-100 pb-2.5 mb-2.5 last:border-0 last:pb-0 last:mb-0">
                        <div>
                            <div class="text-sm font-bold text-gray-800">${LEVEL_LABELS[level]}</div>
                            <div class="text-[11px] text-gray-500">${bandCount} grade band${bandCount === 1 ? '' : 's'}</div>
                        </div>

                        <span class="text-[10px] font-bold px-2.5 py-1 rounded-full border ${configured ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-100 text-gray-500 border-gray-200'}">
                            ${configured ? 'Configured' : 'Not Configured'}
                        </span>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Timetable status
        --------------------------------------------------------------- */

        function renderTimetableStatus(stats) {
            const container = document.getElementById('timetable-status');

            const classTotal = Number(stats.class_timetables_total || 0);
            const classPublished = Number(stats.class_timetables_published || 0);
            const examTotal = Number(stats.exam_timetables_total || 0);
            const examPublished = Number(stats.exam_timetables_published || 0);

            container.innerHTML = `
                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                        <div class="text-[10px] font-bold uppercase text-gray-400">Class Timetables</div>
                        <div class="text-xl font-black text-gray-800 mt-0.5">${classPublished}<span class="text-xs text-gray-400 font-bold"> / ${classTotal}</span></div>
                        <div class="text-[10px] text-gray-500 font-medium mt-0.5">Published</div>
                    </div>

                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                        <div class="text-[10px] font-bold uppercase text-gray-400">Exam Timetables</div>
                        <div class="text-xl font-black text-gray-800 mt-0.5">${examPublished}<span class="text-xs text-gray-400 font-bold"> / ${examTotal}</span></div>
                        <div class="text-[10px] text-gray-500 font-medium mt-0.5">Published</div>
                    </div>
                </div>
            `;
        }

        /* ---------------------------------------------------------------
           Recent panels
        --------------------------------------------------------------- */

        function renderRecentClasses(items) {
            const container = document.getElementById('recent-classes');

            if (!items.length) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No classes created yet.</div>';
                return;
            }

            container.innerHTML = items.map(item => {
                return `
                    <div class="flex items-center justify-between border-b border-gray-100 pb-2.5 mb-2.5 last:border-0 last:pb-0 last:mb-0">
                        <div>
                            <div class="text-sm font-bold text-gray-800">${escapeHtml(item.name)}</div>
                            <div class="text-[11px] text-gray-500">${escapeHtml(LEVEL_LABELS[item.academic_level] || item.academic_level || 'General')}</div>
                        </div>
                        <a href="classes.php" class="text-[10px] font-bold text-primary hover:underline">Open</a>
                    </div>
                `;
            }).join('');
        }

        function renderRecentSubjects(items) {
            const container = document.getElementById('recent-subjects');

            if (!items.length) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No subjects created yet.</div>';
                return;
            }

            container.innerHTML = items.map(item => {
                return `
                    <div class="flex items-center justify-between border-b border-gray-100 pb-2.5 mb-2.5 last:border-0 last:pb-0 last:mb-0">
                        <div>
                            <div class="text-sm font-bold text-gray-800">${escapeHtml(item.title)}</div>
                            <div class="text-[11px] text-gray-500">
                                ${escapeHtml(item.short_code || '')} • ${escapeHtml(LEVEL_LABELS[item.academic_level] || item.academic_level || 'General')}
                            </div>
                        </div>
                        <a href="subjects.php" class="text-[10px] font-bold text-primary hover:underline">Open</a>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Init
        --------------------------------------------------------------- */

        document.addEventListener('DOMContentLoaded', loadSummary);
    </script>
</body>
</html>