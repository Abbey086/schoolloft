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

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function get_profile(PDO $pdo, int $userId): array
{
    $profile = [
        'school_name' => 'School Loft Academy',
        'academic_year' => (int) date('Y'),
        'active_term' => 'Term 1',
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT school_name, academic_year, active_term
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

if ($action !== null) {

    /* ---------------------------------------------------------------------
       DASHBOARD SUMMARY
    --------------------------------------------------------------------- */
    if ($action === 'summary') {
        $profile = get_profile($pdo, $userId);

        $stats = [
            'class_timetables_total' => 0,
            'class_timetables_published' => 0,
            'class_timetables_draft' => 0,
            'exam_timetables_total' => 0,
            'exam_timetables_published' => 0,
            'exam_timetables_draft' => 0,
            'upcoming_exams' => 0,
            'today_lessons' => 0,
        ];

        try {
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'PUBLISHED' THEN 1 ELSE 0 END) AS published,
                    SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) AS draft
                FROM timetables
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $stats['class_timetables_total'] = (int) $row['total'];
                $stats['class_timetables_published'] = (int) $row['published'];
                $stats['class_timetables_draft'] = (int) $row['draft'];
            }
        } catch (PDOException $e) {
            // Ignore.
        }

        try {
            $stmt = $pdo->prepare("
                SELECT 
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'PUBLISHED' THEN 1 ELSE 0 END) AS published,
                    SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) AS draft
                FROM exam_timetables
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $stats['exam_timetables_total'] = (int) $row['total'];
                $stats['exam_timetables_published'] = (int) $row['published'];
                $stats['exam_timetables_draft'] = (int) $row['draft'];
            }
        } catch (PDOException $e) {
            // Ignore.
        }

        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT d.id)
                FROM exam_timetable_days d
                JOIN exam_timetables et ON et.id = d.exam_timetable_id
                WHERE et.user_id = ?
                  AND d.day_date >= CURDATE()
                  AND d.day_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            ");
            $stmt->execute([$userId]);
            $stats['upcoming_exams'] = (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            // Ignore.
        }

        $today = date('l');
        $dayMap = [
            'Monday' => 'MONDAY',
            'Tuesday' => 'TUESDAY',
            'Wednesday' => 'WEDNESDAY',
            'Thursday' => 'THURSDAY',
            'Friday' => 'FRIDAY',
            'Saturday' => 'SATURDAY',
            'Sunday' => 'SUNDAY',
        ];

        $todayUpper = $dayMap[$today] ?? 'MONDAY';

        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT ta.id)
                FROM timetable_allocations ta
                JOIN timetables t ON t.id = ta.timetable_id
                WHERE t.user_id = ?
                  AND t.status = 'PUBLISHED'
                  AND ta.day = ?
            ");
            $stmt->execute([$userId, $todayUpper]);
            $stats['today_lessons'] = (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            // Ignore.
        }

        /* Recent activity */
        $recentClass = [];
        $recentExam = [];

        try {
            $stmt = $pdo->prepare("
                SELECT t.id, t.status, t.updated_at, c.name AS class_name, cs.name AS stream_name
                FROM timetables t
                LEFT JOIN classes c ON c.id = t.class_id AND c.user_id = t.user_id
                LEFT JOIN class_streams cs ON cs.id = t.stream_id AND cs.user_id = t.user_id
                WHERE t.user_id = ?
                ORDER BY t.updated_at DESC
                LIMIT 5
            ");
            $stmt->execute([$userId]);
            $recentClass = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $recentClass = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT et.id, et.status, et.level, et.updated_at, es.title AS exam_title
                FROM exam_timetables et
                LEFT JOIN exam_sets es ON es.id = et.exam_set_id AND es.user_id = et.user_id
                WHERE et.user_id = ?
                ORDER BY et.updated_at DESC
                LIMIT 5
            ");
            $stmt->execute([$userId]);
            $recentExam = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $recentExam = [];
        }

        json_out([
            'ok' => true,
            'profile' => $profile,
            'stats' => $stats,
            'recent_class' => $recentClass,
            'recent_exam' => $recentExam,
        ]);
    }

    /* ---------------------------------------------------------------------
       TODAY'S LESSONS
    --------------------------------------------------------------------- */
    if ($action === 'today') {
        $today = date('l');
        $dayMap = [
            'Monday' => 'MONDAY',
            'Tuesday' => 'TUESDAY',
            'Wednesday' => 'WEDNESDAY',
            'Thursday' => 'THURSDAY',
            'Friday' => 'FRIDAY',
            'Saturday' => 'SATURDAY',
            'Sunday' => 'SUNDAY',
        ];

        $todayUpper = $dayMap[$today] ?? 'MONDAY';

        $lessons = [];

        try {
            $stmt = $pdo->prepare("
                SELECT 
                    ta.id,
                    ta.day,
                    s.start_time,
                    s.end_time,
                    s.label AS slot_label,
                    sub.title AS subject_title,
                    sub.short_code AS subject_code,
                    e.full_name AS teacher_name,
                    c.name AS class_name,
                    cs.name AS stream_name
                FROM timetable_allocations ta
                JOIN timetables t ON t.id = ta.timetable_id
                JOIN timetable_slots s ON s.id = ta.slot_id
                LEFT JOIN subjects sub ON sub.id = ta.subject_id AND sub.user_id = t.user_id
                LEFT JOIN employees e ON e.id = ta.teacher_id AND e.user_id = t.user_id
                LEFT JOIN classes c ON c.id = t.class_id AND c.user_id = t.user_id
                LEFT JOIN class_streams cs ON cs.id = t.stream_id AND cs.user_id = t.user_id
                WHERE t.user_id = ?
                  AND t.status = 'PUBLISHED'
                  AND ta.day = ?
                ORDER BY s.start_time ASC, c.name ASC, cs.name ASC
                LIMIT 50
            ");
            $stmt->execute([$userId, $todayUpper]);
            $lessons = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $lessons = [];
        }

        json_out([
            'ok' => true,
            'today_label' => $today,
            'lessons' => $lessons,
        ]);
    }

    /* ---------------------------------------------------------------------
       UPCOMING EXAMS
    --------------------------------------------------------------------- */
    if ($action === 'upcoming') {
        $exams = [];

        try {
            $stmt = $pdo->prepare("
                SELECT 
                    d.day_date,
                    et.level,
                    es.title AS exam_title,
                    es.short_code AS exam_code,
                    COUNT(p.id) AS paper_count
                FROM exam_timetable_days d
                JOIN exam_timetables et ON et.id = d.exam_timetable_id
                LEFT JOIN exam_sets es ON es.id = et.exam_set_id AND es.user_id = et.user_id
                LEFT JOIN exam_timetable_papers p ON p.day_id = d.id
                WHERE et.user_id = ?
                  AND d.day_date >= CURDATE()
                  AND d.day_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                GROUP BY d.id, d.day_date, et.level, es.title, es.short_code
                ORDER BY d.day_date ASC
                LIMIT 20
            ");
            $stmt->execute([$userId]);
            $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $exams = [];
        }

        json_out([
            'ok' => true,
            'exams' => $exams,
        ]);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Schedule Dashboard</title>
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

        .toast {
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.85rem;
            font-weight: 700;
            box-shadow: 0 10px 18px -10px rgba(0,0,0,0.25);
            animation: fadeIn 0.2s ease-out forwards;
            max-width: 340px;
        }

        .toast-success { background: #0d9488; color: white; }
        .toast-error { background: #dc2626; color: white; }

        #toast-region {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 120;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .stat-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }

        .dashboard-card {
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .dashboard-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 20px -5px rgba(13, 148, 136, 0.15), 0 4px 6px -2px rgba(0,0,0,0.05);
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <div id="toast-region"></div>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-6 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Schedule</span> Dashboard
                </h2>
                <p class="text-sm text-gray-500 mt-1">Overview of class timetables, exam schedules, and upcoming academic activities</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start xl:self-auto">
                <button onclick="openWholeSchoolClassModal()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-school-line text-base text-gray-500"></i> Whole School Class Timetable
                </button>

                <button onclick="openWholeSchoolExamModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-file-list-3-line text-lg"></i> Whole School Exam Schedule
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="schedule_dashboard.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Dashboard</a>
            <a href="class_timetables.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Class Timetables</a>
            <a href="exam_timetables.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Exam Schedules</a>
                     </nav>

        <!-- Stats Grid -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Class Timetables</div>
                <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-class-total">0</div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">
                    <span id="stat-class-published" class="text-emerald-600">0</span> published • 
                    <span id="stat-class-draft" class="text-amber-600">0</span> drafts
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Exam Timetables</div>
                <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-exam-total">0</div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">
                    <span id="stat-exam-published" class="text-emerald-600">0</span> published • 
                    <span id="stat-exam-draft" class="text-amber-600">0</span> drafts
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Upcoming Exams</div>
                <div class="text-2xl font-black text-primary mt-0.5" id="stat-upcoming-exams">0</div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">Next 30 days</div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Today's Lessons</div>
                <div class="text-2xl font-black text-teal-700 mt-0.5" id="stat-today-lessons">0</div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">Scheduled today</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                <i class="ri-flashlight-line text-primary"></i> Quick Actions
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <a href="class_timetables.php" class="dashboard-card bg-gradient-to-br from-teal-50 to-teal-100 border border-teal-200 rounded-xl p-5 flex flex-col items-center text-center group hover:shadow-lg transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-white text-primary flex items-center justify-center text-2xl mb-3 shadow-sm">
                        <i class="ri-calendar-todo-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 text-base">Build Class Timetable</h4>
                    <p class="text-xs text-gray-600 mt-1">Configure lesson schedules</p>
                </a>

                <a href="exam_timetables.php" class="dashboard-card bg-gradient-to-br from-amber-50 to-amber-100 border border-amber-200 rounded-xl p-5 flex flex-col items-center text-center group hover:shadow-lg transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-white text-amber-700 flex items-center justify-center text-2xl mb-3 shadow-sm">
                        <i class="ri-file-paper-2-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 text-base">Schedule Exams</h4>
                    <p class="text-xs text-gray-600 mt-1">Plan examination papers</p>
                </a>

                <button onclick="openWholeSchoolClassModal()" class="dashboard-card bg-gradient-to-br from-blue-50 to-blue-100 border border-blue-200 rounded-xl p-5 flex flex-col items-center text-center group hover:shadow-lg transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-white text-blue-700 flex items-center justify-center text-2xl mb-3 shadow-sm">
                        <i class="ri-school-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 text-base">View All Classes</h4>
                    <p class="text-xs text-gray-600 mt-1">Whole school timetable</p>
                </button>

                <button onclick="openWholeSchoolExamModal()" class="dashboard-card bg-gradient-to-br from-purple-50 to-purple-100 border border-purple-200 rounded-xl p-5 flex flex-col items-center text-center group hover:shadow-lg transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-white text-purple-700 flex items-center justify-center text-2xl mb-3 shadow-sm">
                        <i class="ri-file-list-3-line"></i>
                    </div>
                    <h4 class="font-bold text-gray-800 text-base">View All Exams</h4>
                    <p class="text-xs text-gray-600 mt-1">Complete exam schedule</p>
                </button>
            </div>
        </div>

        <!-- Two Column Layout -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Today's Lessons -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
                <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex items-center justify-between text-xs">
                    <span class="font-bold text-gray-700 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="ri-calendar-check-line text-primary"></i> Today's Lessons
                    </span>
                    <span class="text-gray-500" id="today-label">Loading...</span>
                </div>

                <div id="today-lessons" class="p-4 max-h-96 overflow-y-auto">
                    <div class="py-8 text-center text-gray-400 text-sm">Loading today's schedule...</div>
                </div>
            </div>

            <!-- Upcoming Exams -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
                <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex items-center justify-between text-xs">
                    <span class="font-bold text-gray-700 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="ri-calendar-event-line text-amber-600"></i> Upcoming Exams
                    </span>
                    <span class="text-gray-500">Next 30 days</span>
                </div>

                <div id="upcoming-exams" class="p-4 max-h-96 overflow-y-auto">
                    <div class="py-8 text-center text-gray-400 text-sm">Loading upcoming exams...</div>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 animate-fade-in-up">
            <!-- Recent Class Timetables -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 text-xs">
                    <span class="font-bold text-gray-700 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="ri-history-line text-primary"></i> Recent Class Timetable Activity
                    </span>
                </div>

                <div id="recent-class" class="p-4">
                    <div class="py-8 text-center text-gray-400 text-sm">Loading recent activity...</div>
                </div>
            </div>

            <!-- Recent Exam Timetables -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 text-xs">
                    <span class="font-bold text-gray-700 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="ri-history-line text-amber-600"></i> Recent Exam Schedule Activity
                    </span>
                </div>

                <div id="recent-exam" class="p-4">
                    <div class="py-8 text-center text-gray-400 text-sm">Loading recent activity...</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Whole School Class Timetable Modal -->
    <div id="whole-school-class-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-7xl max-h-[95vh] flex flex-col overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-school-line"></i> Whole School Class Timetable
                </h3>
                <button type="button" onclick="closeModal('whole-school-class-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-2xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-auto bg-gray-50" id="whole-school-class-content">
                <div class="py-12 text-center text-gray-400 text-sm">Loading whole school timetable...</div>
            </div>
        </div>
    </div>

    <!-- Whole School Exam Schedule Modal -->
    <div id="whole-school-exam-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-7xl max-h-[95vh] flex flex-col overflow-hidden animate-fade-in-up">
            <div class="bg-amber-600 px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-file-list-3-line"></i> Whole School Exam Schedule
                </h3>
                <button type="button" onclick="closeModal('whole-school-exam-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-2xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-auto bg-gray-50" id="whole-school-exam-content">
                <div class="py-12 text-center text-gray-400 text-sm">Loading whole school exam schedule...</div>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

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
            const url = `?action=${encodeURIComponent(action)}${opts.query || ''}`;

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
            if (!iso) return '';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d)) return iso;
            return d.toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' });
        }

        function formatTime(time) {
            if (!time) return '';
            return String(time).slice(0, 5);
        }

        function formatDateTime(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (isNaN(d)) return iso;
            return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        }

        /* ---------------------------------------------------------------
           Dashboard loading
        --------------------------------------------------------------- */

        async function loadSummary() {
            const data = await api('summary');

            if (!data.ok) {
                toast(data.error || 'Could not load dashboard.', true);
                return;
            }

            const stats = data.stats;

            document.getElementById('stat-class-total').textContent = stats.class_timetables_total;
            document.getElementById('stat-class-published').textContent = stats.class_timetables_published;
            document.getElementById('stat-class-draft').textContent = stats.class_timetables_draft;

            document.getElementById('stat-exam-total').textContent = stats.exam_timetables_total;
            document.getElementById('stat-exam-published').textContent = stats.exam_timetables_published;
            document.getElementById('stat-exam-draft').textContent = stats.exam_timetables_draft;

            document.getElementById('stat-upcoming-exams').textContent = stats.upcoming_exams;
            document.getElementById('stat-today-lessons').textContent = stats.today_lessons;

            renderRecentClass(data.recent_class);
            renderRecentExam(data.recent_exam);
        }

        async function loadToday() {
            const data = await api('today');
            const container = document.getElementById('today-lessons');

            if (!data.ok) {
                container.innerHTML = `<div class="py-8 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load today\'s lessons.')}</div>`;
                return;
            }

            document.getElementById('today-label').textContent = data.today_label;

            if (!data.lessons.length) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No lessons scheduled for today.</div>';
                return;
            }

            container.innerHTML = data.lessons.map(lesson => {
                const classLabel = lesson.class_name + (lesson.stream_name ? ' ' + lesson.stream_name : '');
                const subjectLabel = lesson.subject_title || 'Subject';
                const subjectCode = lesson.subject_code ? ` (${escapeHtml(lesson.subject_code)})` : '';

                return `
                    <div class="border-b border-gray-100 pb-3 mb-3 last:border-0">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-gray-900 text-sm">${escapeHtml(subjectLabel)}${subjectCode}</div>
                                <div class="text-xs text-gray-600 mt-0.5">${escapeHtml(classLabel)}</div>
                                ${lesson.teacher_name ? `<div class="text-xs text-gray-500 mt-0.5">Teacher: ${escapeHtml(lesson.teacher_name)}</div>` : ''}
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-xs font-bold text-primary">${escapeHtml(formatTime(lesson.start_time))}</div>
                                <div class="text-[10px] text-gray-400">to ${escapeHtml(formatTime(lesson.end_time))}</div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        async function loadUpcoming() {
            const data = await api('upcoming');
            const container = document.getElementById('upcoming-exams');

            if (!data.ok) {
                container.innerHTML = `<div class="py-8 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load upcoming exams.')}</div>`;
                return;
            }

            if (!data.exams.length) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No exams scheduled in the next 30 days.</div>';
                return;
            }

            container.innerHTML = data.exams.map(exam => {
                const levelLabel = {
                    OLEVEL: 'O-Level',
                    ALEVEL: 'A-Level',
                    PRIMARY: 'Primary'
                }[exam.level] || exam.level;

                return `
                    <div class="border-b border-gray-100 pb-3 mb-3 last:border-0">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-gray-900 text-sm">${escapeHtml(exam.exam_title || 'Exam')}</div>
                                <div class="text-xs text-gray-600 mt-0.5">${escapeHtml(levelLabel)} • ${exam.paper_count} paper(s)</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-xs font-bold text-amber-700">${escapeHtml(formatDate(exam.day_date))}</div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderRecentClass(items) {
            const container = document.getElementById('recent-class');

            if (!items.length) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No recent class timetable activity.</div>';
                return;
            }

            container.innerHTML = items.map(item => {
                const label = item.class_name + (item.stream_name ? ' ' + item.stream_name : '');
                const statusClass = item.status === 'PUBLISHED'
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                    : 'bg-amber-50 text-amber-700 border-amber-200';

                return `
                    <div class="border-b border-gray-100 pb-3 mb-3 last:border-0">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-gray-900 text-sm">${escapeHtml(label)}</div>
                                <div class="text-xs text-gray-500 mt-0.5">${escapeHtml(formatDateTime(item.updated_at))}</div>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-1 rounded-full border ${statusClass} shrink-0">
                                ${escapeHtml(item.status)}
                            </span>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderRecentExam(items) {
            const container = document.getElementById('recent-exam');

            if (!items.length) {
                container.innerHTML = '<div class="py-8 text-center text-gray-400 text-sm">No recent exam schedule activity.</div>';
                return;
            }

            const levelLabels = {
                OLEVEL: 'O-Level',
                ALEVEL: 'A-Level',
                PRIMARY: 'Primary'
            };

            container.innerHTML = items.map(item => {
                const levelLabel = levelLabels[item.level] || item.level;
                const statusClass = item.status === 'PUBLISHED'
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                    : 'bg-amber-50 text-amber-700 border-amber-200';

                return `
                    <div class="border-b border-gray-100 pb-3 mb-3 last:border-0">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-gray-900 text-sm">${escapeHtml(item.exam_title || 'Exam')}</div>
                                <div class="text-xs text-gray-500 mt-0.5">${escapeHtml(levelLabel)} • ${escapeHtml(formatDateTime(item.updated_at))}</div>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-1 rounded-full border ${statusClass} shrink-0">
                                ${escapeHtml(item.status)}
                            </span>
                        </div>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Whole school modals
        --------------------------------------------------------------- */

        async function openWholeSchoolClassModal() {
            openModal('whole-school-class-modal');
            const content = document.getElementById('whole-school-class-content');

            content.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">Loading whole school timetable...</div>';

            try {
                const res = await fetch('class_timetables.php?action=school');
                const data = await res.json();

                if (!data.ok) {
                    content.innerHTML = `<div class="py-12 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load whole school timetable.')}</div>`;
                    return;
                }

                renderWholeSchoolClass(data.timetables || []);
            } catch (err) {
                content.innerHTML = '<div class="py-12 text-center text-red-500 text-sm">Could not load whole school timetable.</div>';
            }
        }

        function renderWholeSchoolClass(timetables) {
            const content = document.getElementById('whole-school-class-content');

            if (!timetables.length) {
                content.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">No class timetables found.</div>';
                return;
            }

            content.innerHTML = timetables.map(timetable => {
                const slotMap = {};
                (timetable.slots || []).forEach(slot => {
                    slotMap[slot.id] = slot;
                });

                const rows = (timetable.allocations || []).map(allocation => {
                    const slot = slotMap[allocation.slot_id] || null;

                    return {
                        day: allocation.day,
                        slot_order: slot ? Number(slot.slot_order) : 999,
                        time: slot ? `${formatTime(slot.start_time)} - ${formatTime(slot.end_time)}` : '',
                        subject: allocation.subject_title || 'Subject',
                        subject_code: allocation.subject_code || '',
                        teacher: allocation.teacher_name || 'No teacher'
                    };
                }).sort((a, b) => {
                    const days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
                    if (days.indexOf(a.day) !== days.indexOf(b.day)) {
                        return days.indexOf(a.day) - days.indexOf(b.day);
                    }
                    return a.slot_order - b.slot_order;
                });

                const dayLabels = {
                    MONDAY: 'Monday',
                    TUESDAY: 'Tuesday',
                    WEDNESDAY: 'Wednesday',
                    THURSDAY: 'Thursday',
                    FRIDAY: 'Friday',
                    SATURDAY: 'Saturday',
                    SUNDAY: 'Sunday'
                };

                return `
                    <div class="bg-white border border-gray-200 rounded-xl p-4 mb-4 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <div class="font-black text-gray-800">
                                ${escapeHtml(timetable.class_name || 'Class')}${timetable.stream_name ? ' — ' + escapeHtml(timetable.stream_name) : ''}
                            </div>
                            <span class="text-[10px] font-bold px-2 py-1 rounded-full ${timetable.status === 'PUBLISHED' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'}">
                                ${escapeHtml(timetable.status)}
                            </span>
                        </div>

                        ${rows.length ? `
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-gray-50 text-gray-500 uppercase">
                                            <th class="border border-gray-200 p-2">Day</th>
                                            <th class="border border-gray-200 p-2">Time</th>
                                            <th class="border border-gray-200 p-2">Subject</th>
                                            <th class="border border-gray-200 p-2">Teacher</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${rows.map(row => `
                                            <tr>
                                                <td class="border border-gray-200 p-2">${escapeHtml(dayLabels[row.day] || row.day)}</td>
                                                <td class="border border-gray-200 p-2 font-mono">${escapeHtml(row.time)}</td>
                                                <td class="border border-gray-200 p-2 font-bold">${escapeHtml(row.subject)} ${row.subject_code ? '(' + escapeHtml(row.subject_code) + ')' : ''}</td>
                                                <td class="border border-gray-200 p-2">${escapeHtml(row.teacher)}</td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        ` : '<div class="text-sm text-gray-400">No lessons allocated yet.</div>'}
                    </div>
                `;
            }).join('');
        }

        async function openWholeSchoolExamModal() {
            openModal('whole-school-exam-modal');
            const content = document.getElementById('whole-school-exam-content');

            content.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">Loading whole school exam schedule...</div>';

            try {
                const res = await fetch('exam_timetables.php?action=upcoming&days=365');
                const data = await res.json();

                if (!data.ok) {
                    content.innerHTML = `<div class="py-12 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load whole school exam schedule.')}</div>`;
                    return;
                }

                renderWholeSchoolExam(data.exams || []);
            } catch (err) {
                content.innerHTML = '<div class="py-12 text-center text-red-500 text-sm">Could not load whole school exam schedule.</div>';
            }
        }

        function renderWholeSchoolExam(exams) {
            const content = document.getElementById('whole-school-exam-content');

            if (!exams.length) {
                content.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">No exam schedules found.</div>';
                return;
            }

            const levelLabels = {
                OLEVEL: 'O-Level',
                ALEVEL: 'A-Level',
                PRIMARY: 'Primary'
            };

            content.innerHTML = exams.map(exam => {
                return `
                    <div class="bg-white border border-gray-200 rounded-xl p-4 mb-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="flex-1">
                                <div class="font-black text-gray-800 text-lg">${escapeHtml(exam.exam_title || 'Exam')}</div>
                                <div class="text-xs text-gray-600 mt-1">${escapeHtml(levelLabels[exam.level] || exam.level)} • ${exam.paper_count} paper(s)</div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-bold text-amber-700">${escapeHtml(formatDate(exam.day_date))}</div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Init
        --------------------------------------------------------------- */

        document.addEventListener('DOMContentLoaded', async () => {
            await loadSummary();
            await Promise.all([loadToday(), loadUpcoming()]);
        });
    </script>
</body>
</html>