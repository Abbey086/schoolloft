<?php
require_once __DIR__ . '/subscription_guard.php';

$schoolName = "Account";
$schoolEmail = "";
$schoolLogo = "../global/default.png";

$p =[
    'school_name' => $schoolName,
    'email' => $schoolEmail,
    'school_badge' => $schoolLogo
];
try {
    require_once '../config.php';
    $user_id = $_SESSION['user_id'] ?? null;
    $stmt = $pdo->prepare("SELECT * FROM school_profile WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $dbProf = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($dbProf) {
        $p = array_merge($p, array_filter($dbProf, fn($v) => !is_null($v)));
        $schoolName = $p['school_name'] ?? $schoolName;
        $schoolEmail = $p['email'] ?? $schoolEmail;
        $schoolLogo = $p['school_badge'] ?? $schoolLogo;
    }
     
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user_id]);

        $notif = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
    try {
        $stmt = $pdo->prepare("SELECT status FROM subscriptions WHERE user_id = ? LIMIT 1");
        $stmt->execute([$user_id]);

        $subs =$stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
   
} catch (PDOException $e) {

}


?>
<script src="https://cdn.jsdelivr.net/npm/fuse.js@7.0.0"></script>

<style>

    /* Desktop category mini-menu */
    .nav-category-panel {
        opacity: 0;
        visibility: hidden;
        transform: translateY(-6px);
        pointer-events: none;
        transition: opacity .18s ease, transform .18s ease, visibility .18s ease;
    }

    .nav-category:hover .nav-category-panel,
    .nav-category:focus-within .nav-category-panel,
    .nav-category-panel:hover {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
        pointer-events: auto;
    }

    .nav-category:hover .nav-category-trigger,
    .nav-category:focus-within .nav-category-trigger {
        background: rgb(240 253 250);
        color: rgb(13 148 136);
    }

    .nav-item {
        transition: background .15s ease, color .15s ease, transform .15s ease;
    }

    .nav-item:hover {
        transform: translateX(2px);
    }

    .search-results {
        scrollbar-width: thin;
    }

    @media (max-width: 767px) {
        .desktop-category-menu {
            display: none;
        }
    }
</style>

<header class="fixed top-0 left-0 right-0 z-[20]">
    <!-- Main navigation -->
    <nav class="h-[68px] bg-white/95 backdrop-blur-xl border-b border-slate-200 shadow-sm">
        <div class="h-full max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 flex items-center gap-3">

            <!-- Mobile menu -->
            <button
                id="mobile-menu-button"
                type="button"
                aria-label="Open navigation"
                aria-expanded="false"
                class="lg:hidden shrink-0 w-10 h-10 rounded-xl grid place-items-center text-slate-700 hover:bg-slate-100 transition"
            >
                <i id="mobile-menu-icon" class="ri-menu-4-line text-2xl"></i>
            </button>

            <!-- Brand -->
            <a href="dashboard.php" class="flex items-center gap-2.5 shrink-0 group">
                <div class="  grid place-items-center overflow-hidden ring-1 ring-teal-100 group-hover:ring-teal-200 transition">
                    <img src="../global/logo.svg" class="w-10 h-10 object-contain" alt="School Loft">
                </div>
                
            </a>

            
            <div class="desktop-category-menu hidden lg:flex items-center gap-1 ml-3 flex-1 h-full">

                <!-- Academics -->
                <div class="nav-category relative h-full flex items-center">
                    <button type="button" class="nav-category-trigger px-3 py-2 rounded-xl text-sm font-medium text-slate-700 flex items-center gap-1.5">
                       
                        Academics
                        <i class="ri-arrow-down-s-line text-base text-slate-400"></i>
                    </button>
                    <div class="nav-category-panel absolute top-[calc(100%-3px)] left-0 w-64 bg-white border border-slate-200 rounded-2xl shadow-xl p-2">
                        <div class="px-3 pt-2 pb-1 text-[10px] uppercase tracking-wider font-bold text-slate-400">Academics</div>
                        <a href="academics.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-dashboard-line"></i>Overview</a>
                        <a href="classes.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-community-line"></i>Classes</a>
                        <a href="subjects.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-book-2-line"></i>Subjects</a>
                        <a href="exams.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-file-list-3-line"></i>Examinations</a>
                        <a href="marks.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-edit-box-line"></i>Marks Entries</a>
                        <a href="reports.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-file-chart-line"></i>Report Cards</a>
                        <a href="grading.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-bar-chart-box-line"></i>Grading</a>
                        <a href="promotion.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-arrow-up-circle-line"></i>Promotions</a>
                    </div>
                </div>

                <!-- Accounting -->
                <div class="nav-category relative h-full flex items-center">
                    <button type="button" class="nav-category-trigger px-3 py-2 rounded-xl text-sm font-medium text-slate-700 flex items-center gap-1.5">
                        
                        Accounting
                        <i class="ri-arrow-down-s-line text-base text-slate-400"></i>
                    </button>
                    <div class="nav-category-panel absolute top-[calc(100%-3px)] left-0 w-64 bg-white border border-slate-200 rounded-2xl shadow-xl p-2">
                        <div class="px-3 pt-2 pb-1 text-[10px] uppercase tracking-wider font-bold text-slate-400">Accounting</div>
                        <a href="accounting.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-dashboard-line"></i>Dashboard</a>
                        <a href="ledgers.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-booklet-line"></i>Student Ledgers</a>
                        <a href="receipts.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-receipt-line"></i>Fee Receipts</a>
                        <a href="vouchers.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-coupon-3-line"></i>Payment Vouchers</a>
                        <a href="pettycash.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-cash-line"></i>Petty Cash</a>
                        <a href="bankrec.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-bank-line"></i>Bank Rec</a>
                        <a href="financials.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-line-chart-line"></i>Income & Expense</a>
                    </div>
                </div>

                <!-- Communication -->
                <div class="nav-category relative h-full flex items-center">
                    <button type="button" class="nav-category-trigger px-3 py-2 rounded-xl text-sm font-medium text-slate-700 flex items-center gap-1.5">
                       
                        Communication
                        <i class="ri-arrow-down-s-line text-base text-slate-400"></i>
                    </button>
                    <div class="nav-category-panel absolute top-[calc(100%-3px)] left-0 w-60 bg-white border border-slate-200 rounded-2xl shadow-xl p-2">
                        <div class="px-3 pt-2 pb-1 text-[10px] uppercase tracking-wider font-bold text-slate-400">Broadcast Messages</div>
                        <a href="communicate.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-dashboard-line"></i>Dashboard</a>
                        <a href="sms.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-message-2-line"></i>SMS</a>
                        <a href="email.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-mail-line"></i>Emails</a>
                    </div>
                </div>

                <!-- Students -->
                <div class="nav-category relative h-full flex items-center">
                    <button type="button" class="nav-category-trigger px-3 py-2 rounded-xl text-sm font-medium text-slate-700 flex items-center gap-1.5">
                        
                        Students
                        <i class="ri-arrow-down-s-line text-base text-slate-400"></i>
                    </button>
                    <div class="nav-category-panel absolute top-[calc(100%-3px)] left-0 w-64 bg-white border border-slate-200 rounded-2xl shadow-xl p-2">
                        <div class="px-3 pt-2 pb-1 text-[10px] uppercase tracking-wider font-bold text-slate-400">Students Management</div>
                        <a href="students.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-group-line"></i>View Students</a>
                        <a href="add_student.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-user-add-line"></i>Add Student</a>
                        <a href="houses.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-home-4-line"></i>Houses Management</a>
                        <a href="attendance.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-calendar-check-line"></i>Attendance Logs</a>
                        <a href="disciplinary.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-error-warning-line"></i>Disciplinary</a>
                        <a href="alumni.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-user-star-line"></i>Alumni Records</a>
                    </div>
                </div>

                <!-- Timetable -->
                <div class="nav-category relative h-full flex items-center">
                    <button type="button" class="nav-category-trigger px-3 py-2 rounded-xl text-sm font-medium text-slate-700 flex items-center gap-1.5">
                        
                        Timetable
                        <i class="ri-arrow-down-s-line text-base text-slate-400"></i>
                    </button>
                    <div class="nav-category-panel absolute top-[calc(100%-3px)] left-0 w-60 bg-white border border-slate-200 rounded-2xl shadow-xl p-2">
                        <div class="px-3 pt-2 pb-1 text-[10px] uppercase tracking-wider font-bold text-slate-400">Timetable & Lists</div>
                        <a href="schedule_dashboard.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-dashboard-line"></i>Dashboard</a>
                        <a href="class_timetables.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-calendar-line"></i>Class Timetables</a>
                        <a href="exam_timetables.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-file-calendar-line"></i>Exam Schedules</a>
                    </div>
                </div>

                <!-- Staff -->
                <div class="nav-category relative h-full flex items-center">
                    <button type="button" class="nav-category-trigger px-3 py-2 rounded-xl text-sm font-medium text-slate-700 flex items-center gap-1.5">
                        
                        Staff
                        <i class="ri-arrow-down-s-line text-base text-slate-400"></i>
                    </button>
                    <div class="nav-category-panel absolute top-[calc(100%-3px)] right-0 w-64 bg-white border border-slate-200 rounded-2xl shadow-xl p-2">
                        <div class="px-3 pt-2 pb-1 text-[10px] uppercase tracking-wider font-bold text-slate-400">Employee Management</div>
                        <a href="employees.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-team-line"></i>Employees Directory</a>
                        <a href="payroll.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-money-dollar-circle-line"></i>Payroll Management</a>
                        <a href="leave_attendance.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-calendar-check-line"></i>Leave & Attendance</a>
                        <a href="departments.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-node-tree"></i>Departments & Roles</a>
                        <a href="appraisals.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-award-line"></i>Performance & Appraisals</a>
                        <a href="document_center.php" class="nav-item flex gap-3 items-center p-2.5 rounded-xl hover:bg-teal-50 hover:text-teal-700 text-slate-700 text-sm"><i class="ri-folder-open-line"></i>Document Center</a>
                    </div>
                </div>
            </div>

            <!-- Search -->
            <div class="relative ml-auto w-auto">
                <button id="search-toggle" type="button" aria-label="Search menu" class="lg:hidden w-10 h-10 rounded-xl grid place-items-center text-slate-700 hover:bg-slate-100 transition">
                    <i class="ri-search-2-line text-xl"></i>
                </button>

                <div id="desktop-search" class="hidden lg:flex items-center w-28 lg:w-36 h-10 bg-slate-100 rounded-xl px-1.5 gap-2 focus-within:bg-white focus-within:ring-2 focus-within:ring-teal-100 border border-transparent focus-within:border-teal-200 transition">
                    <i class="ri-search-2-line text-slate-400"></i>
                    <input id="menu-search-desktop" type="search" autocomplete="off" placeholder="Search menu..." class="w-full bg-transparent outline-none text-sm text-slate-700 placeholder:text-slate-400">
                                    </div>
            </div>

           <!-- Profile menu -->
<div class="relative">
    <button
        id="profile-menu-button"
        type="button"
        class="flex items-center gap-2 p-1.5 pr-3 rounded-full hover:bg-slate-100 transition"
        aria-expanded="false"
    >
        <div class=" grid place-items-center">
            <img src="<?php echo $schoolLogo; ?>" class="w-8 h-8 rounded-full object-contain" alt="School Loft">
        </div>

        <div class="hidden lg:block text-left leading-tight">
            <div class="text-sm font-semibold max-w-16 truncate text-slate-800"><?php echo $schoolName; ?></div>
            <div class="text-[11px] text-slate-400"><?php echo $schoolEmail; ?></div>
        </div>

        <i class="ri-arrow-down-s-line text-slate-400"></i>
    </button>

    <!-- Dropdown -->
    <div
        id="profile-menu"
        class="hidden absolute right-0 top-[calc(100%+10px)] w-72 bg-white border border-slate-200 rounded-2xl shadow-2xl overflow-hidden"
    >
        <div class="p-4 bg-slate-50 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class=" grid place-items-center font-bold text-lg">
                    <img src="<?php echo $schoolLogo; ?>" class="w-12 rounded" alt="School Loft">
                </div>

                <div class="min-w-0">
                    <div class="font-semibold text-slate-900 truncate">
                        <?php echo $schoolName; ?>
                    </div>
                    <div class="text-xs text-slate-400 truncate">
                        <?php echo $schoolEmail; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Menu -->
        <div class="p-2">

            <a
                href="dashboard.php"
                class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-slate-50 transition group"
            >
                <span class="w-9 h-9 rounded-lg bg-slate-100 grid place-items-center">
                    <i class="ri-dashboard-line text-slate-500 group-hover:text-teal-600"></i>
                </span>

                <div class="flex-1">
                    <div class="text-sm font-medium text-slate-700">
                        Dashboard
                    </div>
                    <div class="text-xs text-slate-400">
                        Overview of your school
                    </div>
                </div>

                <i class="ri-arrow-right-s-line text-slate-300"></i>
            </a>

            <a
                href="dashboard.php?profile=true"
                class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-slate-50 transition group"
            >
                <span class="w-9 h-9 rounded-lg bg-slate-100 grid place-items-center">
                    <i class="ri-user-line text-slate-500 group-hover:text-teal-600"></i>
                </span>

                <div class="flex-1">
                    <div class="text-sm font-medium text-slate-700">
                        My Profile
                    </div>
                    <div class="text-xs text-slate-400">
                        Personal information
                    </div>
                </div>

                <i class="ri-arrow-right-s-line text-slate-300"></i>
            </a>

            <a
                href="dashboard.php?profile=true"
                class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-slate-50 transition group"
            >
                <span class="w-9 h-9 rounded-lg bg-slate-100 grid place-items-center">
                    <i class="ri-settings-3-line text-slate-500 group-hover:text-teal-600"></i>
                </span>

                <div class="flex-1">
                    <div class="text-sm font-medium text-slate-700">
                        Settings
                    </div>
                    <div class="text-xs text-slate-400">
                        Manage your preferences
                    </div>
                </div>

                <i class="ri-arrow-right-s-line text-slate-300"></i>
            </a>

            <a
                href="subscription.php"
                class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-slate-50 transition group"
            >
                <span class="w-9 h-9 rounded-lg bg-slate-100 grid place-items-center">
                    <i class="ri-vip-crown-line text-slate-500 group-hover:text-teal-600"></i>
                </span>

                <div class="flex-1">
                    <div class="text-sm font-medium text-slate-700">
                        Subscription
                    </div>
                    <div class="text-xs text-slate-400">
                        Plan & billing
                    </div>
                </div>

                <span class="text-[10px] font-bold uppercase tracking-wide px-2 py-1 rounded-full <?= $subs === 'EXPIRED' ? 'bg-red-100 text-red-600' : ($subs === 'EXPIRING_SOON' ? 'bg-amber-100 text-amber-600' : 'bg-emerald-100 text-emerald-600') ?>">
                    <?php echo $subs; ?>
                </span>
            </a>

            <a
                href="notifications.php"
                class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-slate-50 transition group"
            >
                <span class="relative w-9 h-9 rounded-lg bg-slate-100 grid place-items-center">
                    <i class="ri-notification-3-line text-slate-500 group-hover:text-teal-600"></i>

                    <span class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-red-500 text-white text-[9px] font-bold <?php echo $notif == 0 ? 'hidden' : 'grid'; ?> place-items-center">
                        <?php echo $notif; ?>
                    </span>
                </span>

                <div class="flex-1">
                    <div class="text-sm font-medium text-slate-700">
                        Notifications
                    </div>
                    <div class="text-xs text-slate-400">
                        <?php echo $notif == 0 ? 'No' : $notif; ?> unread notifications
                    </div>
                </div>

                <i class="ri-arrow-right-s-line text-slate-300"></i>
            </a>

        </div>

        <!-- Logout -->
        <div class="border-t border-slate-100 p-2">
            <a
                href="../logout.php"
                class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-red-50 text-red-600 transition group"
            >
                <span class="w-9 h-9 rounded-lg bg-red-50 grid place-items-center">
                    <i class="ri-logout-box-r-line"></i>
                </span>

                <div class="flex-1">
                    <div class="text-sm font-semibold">
                        Log Out
                    </div>
                    <div class="text-xs text-red-400">
                        Sign out of School Loft
                    </div>
                </div>
            </a>
        </div>
    </div>
</div>

<script>
const profileButton = document.getElementById('profile-menu-button');
const profileMenu = document.getElementById('profile-menu');

profileButton.addEventListener('click', function (e) {
    e.stopPropagation();

    const isOpen = !profileMenu.classList.contains('hidden');

    profileMenu.classList.toggle('hidden');
    profileButton.setAttribute('aria-expanded', String(!isOpen));
});

document.addEventListener('click', function (e) {
    if (
        !profileMenu.contains(e.target) &&
        !profileButton.contains(e.target)
    ) {
        profileMenu.classList.add('hidden');
        profileButton.setAttribute('aria-expanded', 'false');
    }
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        profileMenu.classList.add('hidden');
        profileButton.setAttribute('aria-expanded', 'false');
    }
});
</script>
        </div>
    </nav>

    <!-- Mobile search -->
    <div id="mobile-search" class="hidden lg:hidden bg-white border-b border-slate-200 px-4 py-3 shadow-sm">
        <div class="flex items-center h-11 rounded-xl bg-slate-100 px-3 gap-2">
            <i class="ri-search-2-line text-slate-400"></i>
            <input id="menu-search-mobile" type="search" autocomplete="off" placeholder="Search menu items..." class="w-full bg-transparent outline-none text-sm">
            <button id="close-mobile-search" type="button" class="text-slate-400"><i class="ri-close-line text-xl"></i></button>
        </div>
    </div>

    <!-- Search results -->
    <div id="menu-search-results" class="hidden absolute top-[68px] left-1/2 -translate-x-1/2 w-[min(620px,calc(100%-24px))] bg-white border border-slate-200 rounded-2xl shadow-2xl overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Menu results</span>
            <span id="search-result-count" class="text-xs text-slate-400"></span>
        </div>
        <div id="search-results-list" class="search-results max-h-[60vh] overflow-y-auto p-2"></div>
    </div>

    <!-- Mobile navigation -->
    <div id="mobile-nav" class="hidden lg:hidden fixed inset-x-0 top-[68px] bottom-0 bg-slate-950/20 backdrop-blur-sm">
        <div class="bg-white h-full w-[min(360px,88vw)] shadow-2xl overflow-y-auto">
            <div class="p-4 space-y-2">
                <a href="dashboard.php" class="flex items-center gap-3 p-3 rounded-xl bg-teal-50 text-teal-700 font-semibold">
                    <i class="ri-dashboard-line text-lg"></i>Dashboard
                </a>

                <div class="mobile-group">
                    <button type="button" class="mobile-group-trigger w-full flex items-center justify-between p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <span class="flex items-center gap-3"><i class="ri-book-open-line text-lg"></i>Academics</span>
                        <i class="ri-arrow-down-s-line"></i>
                    </button>
                    <div class="hidden pl-3 pb-1">
                        <a href="academics.php" class="block p-2.5 text-sm text-slate-600">Overview</a>
                        <a href="classes.php" class="block p-2.5 text-sm text-slate-600">Classes</a>
                        <a href="subjects.php" class="block p-2.5 text-sm text-slate-600">Subjects</a>
                        <a href="exams.php" class="block p-2.5 text-sm text-slate-600">Examinations</a>
                        <a href="marks.php" class="block p-2.5 text-sm text-slate-600">Marks Entries</a>
                        <a href="reports.php" class="block p-2.5 text-sm text-slate-600">Report Cards</a>
                        <a href="grading.php" class="block p-2.5 text-sm text-slate-600">Grading</a>
                        <a href="promotion.php" class="block p-2.5 text-sm text-slate-600">Promotions</a>
                    </div>
                </div>

                <div class="mobile-group">
                    <button type="button" class="mobile-group-trigger w-full flex items-center justify-between p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <span class="flex items-center gap-3"><i class="ri-wallet-3-line text-lg"></i>Accounting</span>
                        <i class="ri-arrow-down-s-line"></i>
                    </button>
                    <div class="hidden pl-3 pb-1">
                        <a href="accounting.php" class="block p-2.5 text-sm text-slate-600">Dashboard</a>
                        <a href="ledgers.php" class="block p-2.5 text-sm text-slate-600">Student Ledgers</a>
                        <a href="receipts.php" class="block p-2.5 text-sm text-slate-600">Fee Receipts</a>
                        <a href="vouchers.php" class="block p-2.5 text-sm text-slate-600">Payment Vouchers</a>
                        <a href="pettycash.php" class="block p-2.5 text-sm text-slate-600">Petty Cash</a>
                        <a href="bankrec.php" class="block p-2.5 text-sm text-slate-600">Bank Rec</a>
                        <a href="financials.php" class="block p-2.5 text-sm text-slate-600">Income & Expense</a>
                    </div>
                </div>

                <div class="mobile-group">
                    <button type="button" class="mobile-group-trigger w-full flex items-center justify-between p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <span class="flex items-center gap-3"><i class="ri-megaphone-line text-lg"></i>Communication</span>
                        <i class="ri-arrow-down-s-line"></i>
                    </button>
                    <div class="hidden pl-3 pb-1">
                        <a href="communicate.php" class="block p-2.5 text-sm text-slate-600">Dashboard</a>
                        <a href="sms.php" class="block p-2.5 text-sm text-slate-600">SMS</a>
                        <a href="email.php" class="block p-2.5 text-sm text-slate-600">Emails</a>
                    </div>
                </div>

                <div class="mobile-group">
                    <button type="button" class="mobile-group-trigger w-full flex items-center justify-between p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <span class="flex items-center gap-3"><i class="ri-graduation-cap-line text-lg"></i>Students</span>
                        <i class="ri-arrow-down-s-line"></i>
                    </button>
                    <div class="hidden pl-3 pb-1">
                        <a href="students.php" class="block p-2.5 text-sm text-slate-600">View Students</a>
                        <a href="add_student.php" class="block p-2.5 text-sm text-slate-600">Add Student</a>
                        <a href="houses.php" class="block p-2.5 text-sm text-slate-600">Houses Management</a>
                        <a href="attendance.php" class="block p-2.5 text-sm text-slate-600">Attendance Logs</a>
                        <a href="disciplinary.php" class="block p-2.5 text-sm text-slate-600">Disciplinary</a>
                        <a href="alumni.php" class="block p-2.5 text-sm text-slate-600">Alumni Records</a>
                    </div>
                </div>

                <div class="mobile-group">
                    <button type="button" class="mobile-group-trigger w-full flex items-center justify-between p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <span class="flex items-center gap-3"><i class="ri-calendar-schedule-line text-lg"></i>Timetable</span>
                        <i class="ri-arrow-down-s-line"></i>
                    </button>
                    <div class="hidden pl-3 pb-1">
                        <a href="schedule_dashboard.php" class="block p-2.5 text-sm text-slate-600">Dashboard</a>
                        <a href="class_timetables.php" class="block p-2.5 text-sm text-slate-600">Class Timetables</a>
                        <a href="exam_timetables.php" class="block p-2.5 text-sm text-slate-600">Exam Schedules</a>
                    </div>
                </div>

                <div class="mobile-group">
                    <button type="button" class="mobile-group-trigger w-full flex items-center justify-between p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <span class="flex items-center gap-3"><i class="ri-team-line text-lg"></i>Staff</span>
                        <i class="ri-arrow-down-s-line"></i>
                    </button>
                    <div class="hidden pl-3 pb-1">
                        <a href="employees.php" class="block p-2.5 text-sm text-slate-600">Employees Directory</a>
                        <a href="payroll.php" class="block p-2.5 text-sm text-slate-600">Payroll Management</a>
                        <a href="leave_attendance.php" class="block p-2.5 text-sm text-slate-600">Leave & Attendance</a>
                        <a href="departments.php" class="block p-2.5 text-sm text-slate-600">Departments & Roles</a>
                        <a href="appraisals.php" class="block p-2.5 text-sm text-slate-600">Performance & Appraisals</a>
                        <a href="document_center.php" class="block p-2.5 text-sm text-slate-600">Document Center</a>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-2 mt-2">
                    <a href="fees.php" class="flex items-center gap-3 p-3 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">
                        <i class="ri-money-dollar-circle-line text-lg"></i>School Fees
                    </a>
                    <a href="../logout.php" class="flex items-center gap-3 p-3 rounded-xl text-red-600 font-semibold hover:bg-red-50">
                        <i class="ri-logout-box-r-line text-lg"></i>Log Out
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<script>
(function () {
    const menuItems = [
        { title: 'Dashboard', category: 'General', href: 'dashboard.php', icon: 'ri-dashboard-line' },

        { title: 'Overview', category: 'Academics', href: 'academics.php', icon: 'ri-dashboard-line' },
        { title: 'Classes', category: 'Academics', href: 'classes.php', icon: 'ri-community-line' },
        { title: 'Subjects', category: 'Academics', href: 'subjects.php', icon: 'ri-book-2-line' },
        { title: 'Examinations', category: 'Academics', href: 'exams.php', icon: 'ri-file-list-3-line' },
        { title: 'Marks Entries', category: 'Academics', href: 'marks.php', icon: 'ri-edit-box-line' },
        { title: 'Report Cards', category: 'Academics', href: 'reports.php', icon: 'ri-file-chart-line' },
        { title: 'Grading', category: 'Academics', href: 'grading.php', icon: 'ri-bar-chart-box-line' },
        { title: 'Promotions', category: 'Academics', href: 'promotion.php', icon: 'ri-arrow-up-circle-line' },

        { title: 'Dashboard', category: 'Accounting', href: 'accounting.php', icon: 'ri-dashboard-line' },
        { title: 'Student Ledgers', category: 'Accounting', href: 'ledgers.php', icon: 'ri-booklet-line' },
        { title: 'Fee Receipts', category: 'Accounting', href: 'receipts.php', icon: 'ri-receipt-line' },
        { title: 'Payment Vouchers', category: 'Accounting', href: 'vouchers.php', icon: 'ri-coupon-3-line' },
        { title: 'Petty Cash', category: 'Accounting', href: 'pettycash.php', icon: 'ri-cash-line' },
        { title: 'Bank Rec', category: 'Accounting', href: 'bankrec.php', icon: 'ri-bank-line' },
        { title: 'Income & Expense', category: 'Accounting', href: 'financials.php', icon: 'ri-line-chart-line' },

        { title: 'Dashboard', category: 'Communication', href: 'communicate.php', icon: 'ri-dashboard-line' },
        { title: 'SMS', category: 'Communication', href: 'sms.php', icon: 'ri-message-2-line' },
        { title: 'Emails', category: 'Communication', href: 'email.php', icon: 'ri-mail-line' },

        { title: 'Dashboard', category: 'School Fees', href: 'fees.php', icon: 'ri-dashboard-line' },

        { title: 'View Students', category: 'Students', href: 'students.php', icon: 'ri-group-line' },
        { title: 'Add Student', category: 'Students', href: 'add_student.php', icon: 'ri-user-add-line' },
        { title: 'Houses Management', category: 'Students', href: 'houses.php', icon: 'ri-home-4-line' },
        { title: 'Attendance Logs', category: 'Students', href: 'attendance.php', icon: 'ri-calendar-check-line' },
        { title: 'Disciplinary', category: 'Students', href: 'disciplinary.php', icon: 'ri-error-warning-line' },
        { title: 'Alumni Records', category: 'Students', href: 'alumni.php', icon: 'ri-user-star-line' },

        { title: 'Dashboard', category: 'Timetable', href: 'schedule_dashboard.php', icon: 'ri-dashboard-line' },
        { title: 'Class Timetables', category: 'Timetable', href: 'class_timetables.php', icon: 'ri-calendar-line' },
        { title: 'Exam Schedules', category: 'Timetable', href: 'exam_timetables.php', icon: 'ri-file-calendar-line' },

        { title: 'Employees Directory', category: 'Staff', href: 'employees.php', icon: 'ri-team-line' },
        { title: 'Payroll Management', category: 'Staff', href: 'payroll.php', icon: 'ri-money-dollar-circle-line' },
        { title: 'Leave & Attendance', category: 'Staff', href: 'leave_attendance.php', icon: 'ri-calendar-check-line' },
        { title: 'Departments & Roles', category: 'Staff', href: 'departments.php', icon: 'ri-node-tree' },
        { title: 'Performance & Appraisals', category: 'Staff', href: 'appraisals.php', icon: 'ri-award-line' },
        { title: 'Document Center', category: 'Staff', href: 'document_center.php', icon: 'ri-folder-open-line' },

        { title: 'Log Out', category: 'Account', href: '../logout.php', icon: 'ri-logout-box-r-line' }
    ];

    const mobileNav = document.getElementById('mobile-nav');
    const mobileButton = document.getElementById('mobile-menu-button');
    const mobileIcon = document.getElementById('mobile-menu-icon');
    const searchResults = document.getElementById('menu-search-results');
    const resultsList = document.getElementById('search-results-list');
    const resultCount = document.getElementById('search-result-count');
    const desktopInput = document.getElementById('menu-search-desktop');
    const mobileInput = document.getElementById('menu-search-mobile');
    const mobileSearch = document.getElementById('mobile-search');
    const searchToggle = document.getElementById('search-toggle');

    const fuse = new Fuse(menuItems, {
        keys: [
            { name: 'title', weight: 0.65 },
            { name: 'category', weight: 0.35 }
        ],
        threshold: 0.35,
        distance: 100,
        ignoreLocation: true,
        minMatchCharLength: 1
    });

    function openMobileNav() {
        mobileNav.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        mobileButton.setAttribute('aria-expanded', 'true');
        mobileIcon.className = 'ri-close-line text-2xl';
    }

    function closeMobileNav() {
        mobileNav.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        mobileButton.setAttribute('aria-expanded', 'false');
        mobileIcon.className = 'ri-menu-4-line text-2xl';
    }

    mobileButton.addEventListener('click', function () {
        mobileNav.classList.contains('hidden') ? openMobileNav() : closeMobileNav();
    });

    mobileNav.addEventListener('click', function (e) {
        if (e.target === mobileNav) closeMobileNav();
    });

    document.querySelectorAll('.mobile-group-trigger').forEach(function (button) {
        button.addEventListener('click', function () {
            const panel = this.nextElementSibling;
            const icon = this.querySelector('i:last-child');
            panel.classList.toggle('hidden');
            icon.classList.toggle('ri-arrow-down-s-line');
            icon.classList.toggle('ri-arrow-up-s-line');
        });
    });

    function renderResults(query) {
        query = query.trim();

        if (!query) {
            searchResults.classList.add('hidden');
            return;
        }

        const results = fuse.search(query).slice(0, 12);
        resultsList.innerHTML = '';

        resultCount.textContent = results.length + (results.length === 1 ? ' result' : ' results');

        if (!results.length) {
            resultsList.innerHTML = `
                <div class="py-10 text-center">
                    <i class="ri-search-eye-line text-3xl text-slate-300"></i>
                    <p class="mt-2 text-sm font-medium text-slate-600">No menu items found</p>
                    <p class="text-xs text-slate-400 mt-1">Try another search term</p>
                </div>
            `;
            searchResults.classList.remove('hidden');
            return;
        }

        results.forEach(function (result) {
            const item = result.item;
            const a = document.createElement('a');
            a.href = item.href;
            a.className = 'flex items-center gap-3 p-3 rounded-xl hover:bg-teal-50 group transition';
            a.innerHTML = `
                <span class="w-9 h-9 rounded-lg bg-slate-100 group-hover:bg-teal-100 grid place-items-center shrink-0">
                    <i class="${item.icon} text-slate-500 group-hover:text-teal-700"></i>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-slate-700 group-hover:text-teal-700">${item.title}</span>
                    <span class="block text-xs text-slate-400 mt-0.5">${item.category}</span>
                </span>
                <i class="ri-arrow-right-s-line text-slate-300 group-hover:text-teal-600"></i>
            `;
            resultsList.appendChild(a);
        });

        searchResults.classList.remove('hidden');
    }

    function closeSearch() {
        searchResults.classList.add('hidden');
        desktopInput && (desktopInput.value = '');
        mobileInput && (mobileInput.value = '');
    }

    if (desktopInput) {
        desktopInput.addEventListener('input', function () {
            renderResults(this.value);
        });
    }

    if (mobileInput) {
        mobileInput.addEventListener('input', function () {
            renderResults(this.value);
        });
    }

    searchToggle.addEventListener('click', function () {
        mobileSearch.classList.toggle('hidden');
        if (!mobileSearch.classList.contains('hidden')) {
            mobileInput.focus();
        } else {
            closeSearch();
        }
    });

    document.getElementById('close-mobile-search').addEventListener('click', function () {
        mobileSearch.classList.add('hidden');
        closeSearch();
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#desktop-search') &&
            !e.target.closest('#mobile-search') &&
            !e.target.closest('#menu-search-results') &&
            !e.target.closest('#search-toggle')) {
            closeSearch();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === '/' && !['INPUT', 'TEXTAREA'].includes(document.activeElement.tagName)) {
            e.preventDefault();
            if (window.innerWidth >= 768) {
                desktopInput.focus();
            } else {
                mobileSearch.classList.remove('hidden');
                mobileInput.focus();
            }
        }

        if (e.key === 'Escape') {
            closeSearch();
            if (window.innerWidth < 768) closeMobileNav();
        }
    });
})();
</script>
