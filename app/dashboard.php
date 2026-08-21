<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../school_login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User';

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $school_name    = trim($_POST['school_name'] ?? '');
    $district       = trim($_POST['district'] ?? '');
    $center_code    = trim($_POST['center_code'] ?? '');
    $email          = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $website        = trim($_POST['website'] ?? '');
    $phone_primary  = trim($_POST['phone_primary'] ?? '');
    $phone_secondary= trim($_POST['phone_secondary'] ?? '');
    $po_box         = trim($_POST['po_box'] ?? '');
    $address        = trim($_POST['address'] ?? '');
    $academic_year  = (int)($_POST['academic_year'] ?? date('Y'));
    $active_term    = trim($_POST['active_term'] ?? 'Term 1');

    if (empty($school_name) || empty($district) || !$email || empty($phone_primary)) {
        $error_message = 'Please fill in all required fields accurately.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT school_badge FROM school_profile WHERE user_id = ? LIMIT 1");
            $stmt->execute([$user_id]);
            $existingProfile = $stmt->fetch(PDO::FETCH_ASSOC);
            $badge_path = $existingProfile['school_badge'] ?? '../global/logo32.png';

            if (isset($_FILES['school_badge']) && $_FILES['school_badge']['error'] === UPLOAD_ERR_OK) {
                $fileTmpPath = $_FILES['school_badge']['tmp_name'];
                $fileName    = $_FILES['school_badge']['name'];
                $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowedExtensions = ['jpg', 'jpeg', 'png', 'svg', 'webp'];

                if (in_array($fileExtension, $allowedExtensions)) {
                    $uploadDir = '../uploads/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $newFileName = 'badge_' . $user_id . '_' . time() . '.' . $fileExtension;
                    $destPath = $uploadDir . $newFileName;

                    if (move_uploaded_file($fileTmpPath, $destPath)) {
                        $badge_path = $destPath;
                    }
                }
            }

            $sql = "INSERT INTO school_profile 
                    (user_id, school_name, district, center_code, email, website, phone_primary, phone_secondary, po_box, address, academic_year, active_term, school_badge)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    school_name = VALUES(school_name),
                    district = VALUES(district),
                    center_code = VALUES(center_code),
                    email = VALUES(email),
                    website = VALUES(website),
                    phone_primary = VALUES(phone_primary),
                    phone_secondary = VALUES(phone_secondary),
                    po_box = VALUES(po_box),
                    address = VALUES(address),
                    academic_year = VALUES(academic_year),
                    active_term = VALUES(active_term),
                    school_badge = VALUES(school_badge)";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $user_id, $school_name, $district, $center_code, $email, $website,
                $phone_primary, $phone_secondary, $po_box, $address, $academic_year, $active_term, $badge_path
            ]);

            $success_message = 'School profile updated successfully!';
        } catch (PDOException $e) {
            $error_message = 'Database error: ' . $e->getMessage();
        }
    }
}

$profile = [
    'school_name'   => "",
    'district'      => 'Kampala District',
    'center_code'   => '',
    'email'         => '',
    'website'       => '',
    'phone_primary' => '',
    'phone_secondary' => '',
    'po_box'        => '',
    'address'       => '',
    'academic_year' => (int)date('Y'),
    'active_term'   => '',
    'school_badge'  => '../global/default.png',
    'expires_at'    => null,
];

try {
    $stmt = $pdo->prepare("SELECT school_profile.*, subscriptions.expires_at FROM school_profile JOIN subscriptions ON school_profile.user_id = subscriptions.user_id WHERE school_profile.user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $dbProfile = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($dbProfile) {
        $profile = array_merge($profile, array_filter($dbProfile, fn($v) => !is_null($v)));
    }
} catch (PDOException $e) {
}
try{
    $stmt = $pdo->prepare("SELECT COUNT(*) AS student_count FROM students WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $studentCountResult = $stmt->fetch(PDO::FETCH_ASSOC);
    $student_count = (int)($studentCountResult['student_count'] ?? 0);
    $stmt = $pdo->prepare("SELECT COUNT(*) AS classes FROM classes WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $classCountResult = $stmt->fetch(PDO::FETCH_ASSOC);
    $class_count = (int)($classCountResult['classes'] ?? 0);
    $stmt = $pdo->prepare("SELECT COUNT(*) AS employee_count FROM employees WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $employeeCountResult = $stmt->fetch(PDO::FETCH_ASSOC);
    $employee_count = (int)($employeeCountResult['employee_count'] ?? 0);

} catch (PDOException $e) {
    $student_count = 0;
    $class_count = 0;
    $employee_count = 0;
}
$expiresAt = $profile['expires_at'] ?? null;
$currentYear = (int)date('Y');
if (date('H') < 12) {
    $greeting = 'Good morning';
} elseif (date('H') < 16) {
    $greeting = 'Good afternoon';
} else {
    $greeting = 'Good evening';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Dashboard & Settings</title>
 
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
      from {
        opacity: 0;
        transform: translateY(20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }

    .animate-fade-in-up {
      animation: fadeInUp 0.6s ease-out forwards;
    }

    .animate-fade-in {
      animation: fadeIn 0.6s ease-out forwards;
    }

    /* Standard de-nested CSS rules */
    .dashboard-card {
      transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .dashboard-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 12px 20px -5px rgba(13, 148, 136, 0.15), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    }

    .stat-card {
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    }

    .form-group {
      margin-bottom: 1rem;
    }

    .form-label {
      display: block;
      font-size: 0.75rem;
      font-weight: 700;
      color: #374151;
      text-transform: uppercase;
      letter-spacing: 0.025em;
      margin-bottom: 0.25rem;
    }

    .form-input {
      width: 100%;
      border: 1px solid #d1d5db;
      border-radius: 0.375rem;
      padding: 0.5rem 0.75rem;
      font-size: 0.875rem;
      background-color: #f9fafb;
      color: #1f2937;
      font-weight: 500;
      transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-input:focus {
      outline: none;
      border-color: #0d9488;
      background-color: #ffffff;
      box-shadow: 0 0 0 2px rgba(13, 148, 136, 0.2);
    }

    .tab-btn {
      padding: 0.5rem 1rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #4b5563;
      border-bottom: 2px solid transparent;
      transition: all 0.2s;
    }

    .tab-btn-active {
      color: #0d9488;
      border-bottom-color: #0d9488;
    }
  </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>
    
    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        
        <?php if (!empty($success_message)): ?>
            <div class="mb-4 p-4 bg-emerald-100 border border-emerald-400 text-emerald-800 rounded-lg text-sm font-semibold flex justify-between items-center">
                <span><?= htmlspecialchars($success_message) ?></span>
                <button onclick="this.parentElement.remove()" class="text-emerald-800 font-bold">&times;</button>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
            <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-800 rounded-lg text-sm font-semibold flex justify-between items-center">
                <span><?= htmlspecialchars($error_message) ?></span>
                <button onclick="this.parentElement.remove()" class="text-red-800 font-bold">&times;</button>
            </div>
        <?php endif; ?>

        <!-- Dashboard Top Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 animate-fade-in-up">
            <div>
                <div class="flex items-center gap-3">
                    <!-- School Badge Avatar Display -->
                    <div class="w-16 h-16 rounded-lg bg-teal-50 border border-teal-200 flex items-center justify-center text-primary font-bold overflow-hidden shadow-sm shrink-0">
                        <img id="current-badge-preview" src="<?= htmlspecialchars($profile['school_badge']) ?>" alt="School Crest" class="w-full h-full object-contain p-1 error-fallback" onerror="this.onerror=null; this.src='../hero32.png';">
                    </div>
                    <div>
                        <h2 class="font-bold text-3xl md:text-5xl text-gray-400">
                            <?php echo $greeting; ?>, <span class="text-primary opacity-100"><?= htmlspecialchars($user_name) ?></span>!
                        </h2>
                        <p class="text-xs md:text-sm text-gray-500 font-medium">
                            <span id="display-school-name" class="font-bold text-gray-700"><?= htmlspecialchars($profile['school_name']) ?></span> • <span id="display-district"><?= htmlspecialchars($profile['district']) ?></span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Quick Info & Profile Trigger -->
            <div class="flex items-center gap-3 self-start md:self-auto">
                <div class="bg-teal-50 border border-teal-200 rounded-lg px-3 py-1.5 text-right hidden sm:block">
                    <div class="text-[10px] font-bold uppercase text-primary tracking-wider">Active Period</div>
                    <div class="text-xs font-black text-gray-800" id="display-active-term"><?= htmlspecialchars($profile['active_term']) ?>, <?= htmlspecialchars((string)$profile['academic_year']) ?></div>
                </div>
                <button onclick="openModal('school-settings-modal')" class="bg-primary hover:bg-primary-dark text-white px-4 py-2.5 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-2">
                    <i class="ri-settings-4-line text-lg"></i>
                    <span>School Profile & Settings</span>
                </button>
            </div>
        </div>

        <!-- Quick Metrics Overview -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Active Students</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5"><?php echo $student_count; ?></div>
                    <div class="text-[10px] text-emerald-600 font-bold mt-0.5"><i class="ri-arrow-right-s-line"></i> <?php echo $class_count; ?> classes</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-teal-50 text-primary flex items-center justify-center text-xl shrink-0">
                    <i class="ri-user-6-line"></i>
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Staff Members</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5"><?php echo $employee_count; ?></div>
                    <div class="text-[10px] text-gray-500 font-medium mt-0.5">All employees</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-xl shrink-0">
                    <i class="ri-user-line"></i>
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">Current Plan</div>
                    <div class="text-2xl font-black text-teal-600 mt-0.5">Subscribed</div>
                    <div class="text-[12px] text-emerald-600 font-bold mt-0.5">Expiry: <?php echo date('d M Y', strtotime($expiresAt)); ?></div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shrink-0">
                    <i class="ri-vip-crown-line"></i>
                </div>
            </div>

            <div class="stat-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold uppercase text-gray-400">System Status</div>
                    <div class="text-2xl font-black text-emerald-600 mt-0.5">Online</div>
                    <div class="text-[10px] text-gray-500 font-medium mt-0.5">Sync Active</div>
                </div>
                <div class="w-10 h-10 rounded-lg bg-teal-50 text-primary flex items-center justify-center text-xl shrink-0">
                    <i class="ri-pulse-line"></i>
                </div>
            </div>
        </div>

        <!-- Dashboard Modules Grid -->
        <div class="mb-4">
            <h3 class="text-xs font-bold uppercase text-gray-400 tracking-wider mb-4 flex items-center gap-2">
                <i class="ri-apps-2-line text-primary"></i> Main Operating Modules
            </h3>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4 animate-fade-in-up">
                
                <!-- Academics -->
                <div onclick="window.location.href = 'academics.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-graduation-cap-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Academics & Reports</h4>
                        <p class="text-xs text-gray-500 mt-1">Exams, report cards & marksheet entries</p>
                    </div>
                </div>

                <!-- Accounting -->
                <div onclick="window.location.href = 'accounting.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-calculator-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Accounting</h4>
                        <p class="text-xs text-gray-500 mt-1">Income, expense logs & ledgers</p>
                    </div>
                </div>

                <!-- Broadcast Messages -->
                <div onclick="window.location.href = 'communicate.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-broadcast-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Broadcast Messages</h4>
                        <p class="text-xs text-gray-500 mt-1">SMS dispatches & parent notices</p>
                    </div>
                </div>

                <!-- Student Management -->
                <div onclick="window.location.href = 'students.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-user-6-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Student Management</h4>
                        <p class="text-xs text-gray-500 mt-1">Enrolment, classes & profiles</p>
                    </div>
                </div>

                <!-- Employee Management -->
                <div onclick="window.location.href = 'employees.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-user-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Employee Management</h4>
                        <p class="text-xs text-gray-500 mt-1">Staff directory, payroll & appraisal</p>
                    </div>
                </div>

                <!-- Timetable & Schedule -->
                <div onclick="window.location.href = 'schedule_dashboard.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-calendar-todo-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Timetable & Schedule</h4>
                        <p class="text-xs text-gray-500 mt-1">Class routines & exam schedules</p>
                    </div>
                </div>

                <!-- Subscription & Billing (Replaced Fees) -->
                <div onclick="window.location.href = 'subscription.php'" class="dashboard-card bg-white border border-gray-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm">
                        <i class="ri-vip-crown-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">Subscription & Plans</h4>
                        <p class="text-xs text-gray-500 mt-1">Manage plan, billing & renewals</p>
                    </div>
                </div>

                <!-- Settings Trigger Card -->
                <div onclick="openModal('school-settings-modal')" class="dashboard-card bg-teal-50/50 border border-teal-200 hover:border-primary cursor-pointer rounded-xl p-5 flex flex-col justify-between items-center text-center group">
                    <div class="w-16 h-16 rounded-2xl bg-white text-primary group-hover:bg-primary group-hover:text-white transition-colors flex items-center justify-center text-3xl mb-3 shadow-sm border border-teal-100">
                        <i class="ri-settings-3-line"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-gray-800 group-hover:text-primary transition-colors text-base">School Profile & Setup</h4>
                        <p class="text-xs text-gray-500 mt-1">Update name, badge, contact & terms</p>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- Comprehensive School Profile & Settings Modal -->
    <div id="school-settings-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            
            <!-- Modal Header -->
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <div class="flex items-center gap-2">
                    <i class="ri-hospital-line text-2xl"></i>
                    <div>
                        <h3 class="font-bold text-lg leading-tight">School Profile & System Settings</h3>
                        <p class="text-xs text-teal-100">Configure institution information and default academic terms</p>
                    </div>
                </div>
                <button onclick="closeModal('school-settings-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-2xl"></i>
                </button>
            </div>

            <!-- Settings Form -->
            <form id="profileSettingsForm" action="" method="POST" enctype="multipart/form-data" class="p-6 overflow-y-auto space-y-6" novalidate>
                <input type="hidden" name="action" value="update_profile">
                
                <!-- Section 1: Institution Identity -->
                <div>
                    <h4 class="text-xs font-bold uppercase text-primary tracking-wider mb-3 pb-1 border-b border-gray-200 flex items-center gap-1.5">
                        <i class="ri-government-line"></i> Institution Identity
                    </h4>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        
                        <!-- Badge Upload -->
                        <div class="md:col-span-1 flex flex-col items-center justify-center p-4 bg-gray-50 border border-dashed border-gray-300 rounded-lg text-center">
                            <div class="w-24 h-24 rounded-lg bg-white border border-gray-200 flex items-center justify-center p-2 mb-3 shadow-sm overflow-hidden">
                                <img id="badge-preview" src="<?= htmlspecialchars($profile['school_badge']) ?>" alt="Badge Preview" class="max-h-full max-w-full object-contain">
                            </div>
                            <label class="cursor-pointer bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 px-3 py-1.5 rounded text-xs font-bold transition-colors">
                                <i class="ri-upload-2-line"></i> Change Crest
                                <input type="file" name="school_badge" id="school_badge" accept="image/*" class="hidden" onchange="previewImage(this)">
                            </label>
                            <span class="text-[10px] text-gray-400 mt-1">PNG, JPG or SVG (Max 2MB)</span>
                            <p id="badgeError" class="text-red-500 text-xs mt-1 hidden"></p>
                        </div>

                        <!-- Main Names & District -->
                        <div class="md:col-span-2 space-y-3">
                            <div class="form-group mb-0">
                                <label class="form-label">Official School Name *</label>
                                <input type="text" name="school_name" id="input-school-name" value="<?= htmlspecialchars($profile['school_name']) ?>" required class="form-input">
                                <p id="schoolNameError" class="text-red-500 text-xs mt-1 hidden"></p>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="form-group mb-0">
                                    <label class="form-label">District / Region *</label>
                                    <input type="text" name="district" id="input-district" value="<?= htmlspecialchars($profile['district']) ?>" required class="form-input">
                                    <p id="districtError" class="text-red-500 text-xs mt-1 hidden"></p>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="form-label">School Center Code</label>
                                    <input type="text" name="center_code" id="center_code" value="<?= htmlspecialchars($profile['center_code']) ?>" class="form-input font-mono">
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Section 2: Contact & Location Details -->
                <div>
                    <h4 class="text-xs font-bold uppercase text-primary tracking-wider mb-3 pb-1 border-b border-gray-200 flex items-center gap-1.5">
                        <i class="ri-contacts-book-line"></i> Contact & Location Information
                    </h4>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="form-group">
                            <label class="form-label">School Email Address *</label>
                            <input type="email" name="email" id="input-email" value="<?= htmlspecialchars($profile['email']) ?>" required class="form-input">
                            <p id="emailError" class="text-red-500 text-xs mt-1 hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Official Website URL</label>
                            <input type="url" name="website" id="input-website" value="<?= htmlspecialchars($profile['website']) ?>" class="form-input">
                            <p id="websiteError" class="text-red-500 text-xs mt-1 hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Primary Telephone Number *</label>
                            <input type="tel" name="phone_primary" id="input-phone-primary" value="<?= htmlspecialchars($profile['phone_primary']) ?>" required class="form-input">
                            <p id="phonePrimaryError" class="text-red-500 text-xs mt-1 hidden"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Secondary / Accounts Line</label>
                            <input type="tel" name="phone_secondary" id="input-phone-secondary" value="<?= htmlspecialchars($profile['phone_secondary']) ?>" class="form-input">
                        </div>

                        <div class="form-group">
                            <label class="form-label">P.O. Box Address</label>
                            <input type="text" name="po_box" value="<?= htmlspecialchars($profile['po_box']) ?>" class="form-input">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Physical Street Address</label>
                            <input type="text" name="address" value="<?= htmlspecialchars($profile['address']) ?>" class="form-input">
                        </div>
                    </div>
                </div>

                <!-- Section 3: Academic Calendar & System State -->
                <div>
                    <h4 class="text-xs font-bold uppercase text-primary tracking-wider mb-3 pb-1 border-b border-gray-200 flex items-center gap-1.5">
                        <i class="ri-calendar-check-line"></i> Academic Term Configuration
                    </h4>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="form-group">
                            <label class="form-label">Active Academic Year *</label>
                            <select name="academic_year" id="input-academic-year" class="form-input font-bold">
                                <?php 
                                for ($y = $currentYear; $y <= $currentYear + 5; $y++): 
                                    $selected = ($y === (int)$profile['academic_year']) ? 'selected' : '';
                                ?>
                                    <option value="<?= $y ?>" <?= $selected ?>><?= $y ?> Academic Year</option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Active Term *</label>
                            <select name="active_term" id="input-active-term" class="form-input font-bold">
                                <option value="Term 1" <?= $profile['active_term'] === 'Term 1' ? 'selected' : '' ?>>Term 1</option>
                                <option value="Term 2" <?= $profile['active_term'] === 'Term 2' ? 'selected' : '' ?>>Term 2</option>
                                <option value="Term 3" <?= $profile['active_term'] === 'Term 3' ? 'selected' : '' ?>>Term 3</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Modal Actions -->
                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <button type="button" onclick="closeModal('school-settings-modal')" class="px-4 py-2 border rounded-lg text-sm text-gray-600 font-medium hover:bg-gray-100 transition-colors">
                        Cancel
                    </button>
                    <button type="submit" class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg text-sm font-bold transition-colors shadow-sm flex items-center gap-1.5">
                        <i class="ri-save-3-line"></i> Save Profile Settings
                    </button>
                </div>

            </form>
        </div>
    </div>

    <!-- JS Logic for Modal, Preview & Real-time Inline Validation -->
    <script>
        function openModal(id) {
            document.getElementById(id).classList.remove('hidden');
        }

        function closeModal(id) {
            document.getElementById(id).classList.add('hidden');
        }

        function previewImage(input) {
            const badgeError = document.getElementById('badgeError');
            if (input.files && input.files[0]) {
                const file = input.files[0];
                if (file.size > 2 * 1024 * 1024) { // 2MB Limit
                    badgeError.textContent = 'File size exceeds 2MB limit.';
                    badgeError.classList.remove('hidden');
                    input.value = '';
                    return;
                }
                badgeError.classList.add('hidden');
                const reader = new FileReader();
                reader.onload = function (e) {
                    document.getElementById('badge-preview').src = e.target.result;
                    document.getElementById('current-badge-preview').src = e.target.result;
                }
                reader.readAsDataURL(file);
            }
        }

        // --- Real-time Inline Validation ---
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('profileSettingsForm');
            
            const schoolNameInput = document.getElementById('input-school-name');
            const districtInput = document.getElementById('input-district');
            const emailInput = document.getElementById('input-email');
            const websiteInput = document.getElementById('input-website');
            const phonePrimaryInput = document.getElementById('input-phone-primary');
            const academicYearSelect = document.getElementById('input-academic-year');
            const activeTermSelect = document.getElementById('input-active-term');

            const setError = (input, errorEl, message) => {
                input.classList.add('border-red-500');
                input.classList.remove('border-gray-300', 'border-teal-500');
                errorEl.textContent = message;
                errorEl.classList.remove('hidden');
            };

            const setSuccess = (input, errorEl) => {
                input.classList.remove('border-red-500', 'border-gray-300');
                input.classList.add('border-teal-500');
                errorEl.textContent = '';
                errorEl.classList.add('hidden');
            };

            const validateSchoolName = () => {
                const val = schoolNameInput.value.trim();
                document.getElementById('display-school-name').innerText = val || 'School Name';
                if (val === '') {
                    setError(schoolNameInput, document.getElementById('schoolNameError'), 'School name is required.');
                    return false;
                }
                setSuccess(schoolNameInput, document.getElementById('schoolNameError'));
                return true;
            };

            const validateDistrict = () => {
                const val = districtInput.value.trim();
                document.getElementById('display-district').innerText = val || 'District';
                if (val === '') {
                    setError(districtInput, document.getElementById('districtError'), 'District / Region is required.');
                    return false;
                }
                setSuccess(districtInput, document.getElementById('districtError'));
                return true;
            };

            const validateEmail = () => {
                const val = emailInput.value.trim();
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (val === '') {
                    setError(emailInput, document.getElementById('emailError'), 'Email address is required.');
                    return false;
                } else if (!emailRegex.test(val)) {
                    setError(emailInput, document.getElementById('emailError'), 'Please enter a valid email address.');
                    return false;
                }
                setSuccess(emailInput, document.getElementById('emailError'));
                return true;
            };

            const validateWebsite = () => {
                const val = websiteInput.value.trim();
                if (val !== '') {
                    const urlRegex = /^(https?:\/\/)?([\w\d\-_]+\.)+[\w\d\-_]+(\/.*)?$/i;
                    if (!urlRegex.test(val)) {
                        setError(websiteInput, document.getElementById('websiteError'), 'Please enter a valid URL.');
                        return false;
                    }
                }
                setSuccess(websiteInput, document.getElementById('websiteError'));
                return true;
            };

            const validatePhonePrimary = () => {
                const val = phonePrimaryInput.value.trim();
                if (val === '') {
                    setError(phonePrimaryInput, document.getElementById('phonePrimaryError'), 'Primary telephone number is required.');
                    return false;
                }
                setSuccess(phonePrimaryInput, document.getElementById('phonePrimaryError'));
                return true;
            };

            const updateActivePeriodDisplay = () => {
                const term = activeTermSelect.value;
                const year = academicYearSelect.value;
                document.getElementById('display-active-term').innerText = `${term}, ${year}`;
            };

            // Event Listeners
            schoolNameInput.addEventListener('input', validateSchoolName);
            districtInput.addEventListener('input', validateDistrict);
            emailInput.addEventListener('input', validateEmail);
            websiteInput.addEventListener('input', validateWebsite);
            phonePrimaryInput.addEventListener('input', validatePhonePrimary);
            
            activeTermSelect.addEventListener('change', updateActivePeriodDisplay);
            academicYearSelect.addEventListener('change', updateActivePeriodDisplay);

            // Form Submit Interception
            form.addEventListener('submit', (e) => {
                const isNameValid = validateSchoolName();
                const isDistrictValid = validateDistrict();
                const isEmailValid = validateEmail();
                const isWebsiteValid = validateWebsite();
                const isPhoneValid = validatePhonePrimary();

                if (!isNameValid || !isDistrictValid || !isEmailValid || !isWebsiteValid || !isPhoneValid) {
                    e.preventDefault();
                }
            });
        });

        const url = new URL(window.location.href);
        const showprofile = url.searchParams.get('profile');
        if (showprofile === 'true') {
            openModal('school-settings-modal');
        }
    </script>
</body>
</html>