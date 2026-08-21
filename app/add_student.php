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

function allowed_student_levels(): array
{
    return ['NURSERY', 'PRIMARY', 'OLEVEL', 'ALEVEL'];
}

function ensure_student_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS students (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                admission_number VARCHAR(80) NOT NULL,
                upi_lin VARCHAR(80) NULL,
                nin_passport VARCHAR(150) NULL,
                photo VARCHAR(255) NULL,
                first_name VARCHAR(120) NOT NULL,
                middle_name VARCHAR(120) NULL,
                last_name VARCHAR(120) NOT NULL,
                preferred_name VARCHAR(120) NULL,
                gender ENUM('MALE','FEMALE') NOT NULL DEFAULT 'MALE',
                date_of_birth DATE NULL,
                nationality VARCHAR(120) NOT NULL DEFAULT 'Uganda',
                religion VARCHAR(120) NULL,
                primary_language VARCHAR(120) NULL,
                academic_level VARCHAR(20) NOT NULL DEFAULT 'OLEVEL',
                class_id INT UNSIGNED NULL,
                stream_id INT UNSIGNED NULL,
                boarding_status VARCHAR(20) NOT NULL DEFAULT 'DAY',
                house_id INT UNSIGNED NULL,
                prefectship_role VARCHAR(150) NULL,
                enrollment_status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
                date_joined DATE NULL,
                date_left DATE NULL,
                medical_conditions TEXT NULL,
                allergies TEXT NULL,
                disabilities TEXT NULL,
                special_needs TEXT NULL,
                guardian_name VARCHAR(150) NOT NULL,
                guardian_relationship VARCHAR(60) NOT NULL DEFAULT 'Father',
                guardian_country VARCHAR(120) NULL DEFAULT 'Uganda',
                guardian_country_code VARCHAR(12) NULL DEFAULT '+256',
                guardian_phone VARCHAR(60) NOT NULL,
                guardian_alt_phone VARCHAR(60) NULL,
                guardian_email VARCHAR(150) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_students_user_admission (user_id, admission_number)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS student_subjects (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                subject_id INT UNSIGNED NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_student_subjects_unique (user_id, student_id, subject_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if tables already exist or DDL is restricted.
    }
}

ensure_student_tables($pdo);

function save_student_photo(string $photoData, int $userId): ?string
{
    if ($photoData === '') {
        return null;
    }

    if (!preg_match('/^data:image\/(png|jpe?g|webp);base64,/', $photoData, $matches)) {
        return null;
    }

    $extension = strtolower($matches[1]);
    if ($extension === 'jpeg') {
        $extension = 'jpg';
    }

    $base64 = substr($photoData, strpos($photoData, ',') + 1);
    $binary = base64_decode($base64, true);

    if ($binary === false) {
        return null;
    }

    if (strlen($binary) > 2 * 1024 * 1024) {
        return null;
    }

    $uploadDir = __DIR__ . '/../uploads/students/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = 'student_' . $userId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $fullPath = $uploadDir . $fileName;

    if (file_put_contents($fullPath, $binary) === false) {
        return null;
    }

    return '../uploads/students/' . $fileName;
}

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       META: classes, streams, houses, subjects
    --------------------------------------------------------------------- */
    if ($action === 'meta') {
        $classes = [];
        $streams = [];
        $houses = [];
        $subjects = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, name, no_stream
                FROM classes
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $stmt->execute([$userId]);
            $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $classes = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, class_id, name
                FROM class_streams
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $stmt->execute([$userId]);
            $streams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $streams = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, name
                FROM houses
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $stmt->execute([$userId]);
            $houses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $houses = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, academic_level, compulsoriness, category
                FROM subjects
                WHERE user_id = ?
                ORDER BY title ASC
            ");
            $stmt->execute([$userId]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $subjects = [];
        }

        json_out([
            'ok' => true,
            'classes' => $classes,
            'streams' => $streams,
            'houses' => $houses,
            'subjects' => $subjects,
        ]);
    }

    /* ---------------------------------------------------------------------
       CREATE STUDENT
    --------------------------------------------------------------------- */
    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $admissionNumber = str_field($_POST, 'admission_number');
        $upiLin = str_field($_POST, 'upi_lin') !== '' ? str_field($_POST, 'upi_lin') : null;
        $ninPassport = str_field($_POST, 'nin_passport') !== '' ? str_field($_POST, 'nin_passport') : null;
        $photoData = str_field($_POST, 'photo_data');

        $firstName = str_field($_POST, 'first_name');
        $middleName = str_field($_POST, 'middle_name') !== '' ? str_field($_POST, 'middle_name') : null;
        $lastName = str_field($_POST, 'last_name');
        $preferredName = str_field($_POST, 'preferred_name') !== '' ? str_field($_POST, 'preferred_name') : null;

        $gender = strtoupper(str_field($_POST, 'gender'));
        $dateOfBirth = str_field($_POST, 'date_of_birth');
        $nationality = str_field($_POST, 'nationality', 'Uganda');
        $religion = str_field($_POST, 'religion') !== '' ? str_field($_POST, 'religion') : null;
        $primaryLanguage = str_field($_POST, 'primary_language') !== '' ? str_field($_POST, 'primary_language') : null;

        $academicLevel = strtoupper(str_field($_POST, 'academic_level'));
        $classId = ($_POST['class_id'] ?? '') !== '' ? (int) $_POST['class_id'] : null;
        $streamId = ($_POST['stream_id'] ?? '') !== '' ? (int) $_POST['stream_id'] : null;
        $boardingStatus = strtoupper(str_field($_POST, 'boarding_status', 'DAY'));
        $houseId = ($_POST['house_id'] ?? '') !== '' ? (int) $_POST['house_id'] : null;
        $prefectshipRole = str_field($_POST, 'prefectship_role') !== '' ? str_field($_POST, 'prefectship_role') : null;
        $enrollmentStatus = strtoupper(str_field($_POST, 'enrollment_status', 'ACTIVE'));
        $dateJoined = str_field($_POST, 'date_joined');
        $dateLeft = str_field($_POST, 'date_left');

        $medicalConditions = str_field($_POST, 'medical_conditions') !== '' ? str_field($_POST, 'medical_conditions') : null;
        $allergies = str_field($_POST, 'allergies') !== '' ? str_field($_POST, 'allergies') : null;
        $disabilities = str_field($_POST, 'disabilities') !== '' ? str_field($_POST, 'disabilities') : null;
        $specialNeeds = str_field($_POST, 'special_needs') !== '' ? str_field($_POST, 'special_needs') : null;

        $guardianName = str_field($_POST, 'guardian_name');
        $guardianRelationship = str_field($_POST, 'guardian_relationship', 'Father');
        $guardianCountry = str_field($_POST, 'guardian_country', 'Uganda');
        $guardianCountryCode = str_field($_POST, 'guardian_country_code', '+256');
        $guardianPhone = str_field($_POST, 'guardian_phone');
        $guardianAltPhone = str_field($_POST, 'guardian_alt_phone') !== '' ? str_field($_POST, 'guardian_alt_phone') : null;
        $guardianEmail = str_field($_POST, 'guardian_email') !== '' ? str_field($_POST, 'guardian_email') : null;

        $errors = [];

        if ($admissionNumber === '') {
            $errors[] = 'Admission number is required.';
        }

        if ($firstName === '') {
            $errors[] = 'First name is required.';
        }

        if ($lastName === '') {
            $errors[] = 'Last name is required.';
        }

        if (!in_array($gender, ['MALE', 'FEMALE'], true)) {
            $errors[] = 'Please select a valid gender.';
        }

        if ($dateOfBirth === '' || !DateTime::createFromFormat('Y-m-d', $dateOfBirth)) {
            $errors[] = 'A valid date of birth is required.';
        }

        if (!in_array($academicLevel, allowed_student_levels(), true)) {
            $errors[] = 'Please select a valid academic level.';
        }

        if (!in_array($boardingStatus, ['DAY', 'BOARDING'], true)) {
            $boardingStatus = 'DAY';
        }

        if (!in_array($enrollmentStatus, ['ACTIVE', 'SUSPENDED', 'TRANSFERRED', 'EXPELLED', 'ALUMNI'], true)) {
            $enrollmentStatus = 'ACTIVE';
        }

        if ($dateJoined !== '' && !DateTime::createFromFormat('Y-m-d', $dateJoined)) {
            $errors[] = 'Date joined is invalid.';
        }

        if ($dateLeft !== '' && !DateTime::createFromFormat('Y-m-d', $dateLeft)) {
            $errors[] = 'Date left is invalid.';
        }

        if ($guardianName === '') {
            $errors[] = 'Guardian name is required.';
        }

        if ($guardianPhone === '') {
            $errors[] = 'Guardian primary phone number is required.';
        }

        if ($guardianEmail !== null && !filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Guardian email address is invalid.';
        }

        if ($errors) {
            json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
        }

        if ($dateJoined === '') {
            $dateJoined = date('Y-m-d');
        }

        if ($dateLeft === '') {
            $dateLeft = null;
        }

        /* Validate optional linked records safely */
        if ($classId !== null) {
            try {
                $stmt = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND user_id = ?");
                $stmt->execute([$classId, $userId]);
                if (!$stmt->fetchColumn()) {
                    $classId = null;
                }
            } catch (PDOException $e) {
                $classId = null;
            }
        }

        if ($streamId !== null) {
            try {
                $stmt = $pdo->prepare("SELECT id, class_id FROM class_streams WHERE id = ? AND user_id = ?");
                $stmt->execute([$streamId, $userId]);
                $stream = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$stream) {
                    $streamId = null;
                } elseif ($classId !== null && (int) $stream['class_id'] !== $classId) {
                    $streamId = null;
                }
            } catch (PDOException $e) {
                $streamId = null;
            }
        }

        if ($houseId !== null) {
            try {
                $stmt = $pdo->prepare("SELECT id FROM houses WHERE id = ? AND user_id = ?");
                $stmt->execute([$houseId, $userId]);
                if (!$stmt->fetchColumn()) {
                    $houseId = null;
                }
            } catch (PDOException $e) {
                $houseId = null;
            }
        }

        /* Subjects validation using added subjects + compulsoriness */
        $subjectIdsRaw = $_POST['subject_ids'] ?? [];
        if (!is_array($subjectIdsRaw)) {
            $subjectIdsRaw = [];
        }

        $subjectIds = array_values(array_unique(array_filter(array_map('intval', $subjectIdsRaw))));
        $subjectMap = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, compulsoriness
                FROM subjects
                WHERE user_id = ? AND academic_level = ?
            ");
            $stmt->execute([$userId, $academicLevel]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $subjectMap[(int) $row['id']] = $row['compulsoriness'];
            }
        } catch (PDOException $e) {
            $subjectMap = [];
        }

        $validSubjectIds = [];

        if (!empty($subjectMap)) {
            foreach ($subjectIds as $subjectId) {
                if (isset($subjectMap[$subjectId])) {
                    $validSubjectIds[] = $subjectId;
                }
            }

            if ($academicLevel === 'OLEVEL') {
                $compulsoryIds = array_keys(array_filter($subjectMap, fn($c) => $c === 'COMPULSORY'));
                $maxAllowed = max(9, count($compulsoryIds));

                $missingCompulsory = array_diff($compulsoryIds, $validSubjectIds);

                if (!empty($missingCompulsory)) {
                    json_out(['ok' => false, 'error' => 'All compulsory O-Level subjects must be selected.'], 422);
                }

                if (count($validSubjectIds) < 7 || count($validSubjectIds) > $maxAllowed) {
                    json_out(['ok' => false, 'error' => "O-Level students must take at least 7 subjects and at most {$maxAllowed} subjects."], 422);
                }
            }

            if ($academicLevel === 'ALEVEL') {
                $principalCount = 0;
                $subsidiaryCount = 0;

                foreach ($validSubjectIds as $subjectId) {
                    if ($subjectMap[$subjectId] === 'SUBSIDIARY') {
                        $subsidiaryCount++;
                    } else {
                        $principalCount++;
                    }
                }

                if ($principalCount !== 3 || $subsidiaryCount !== 2) {
                    json_out(['ok' => false, 'error' => 'A-Level students must select exactly 3 principal subjects and 2 subsidiary subjects.'], 422);
                }
            }
        } else {
            $validSubjectIds = [];
        }

        /* Save photo */
        $photoPath = save_student_photo($photoData, $userId);

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO students (
                    user_id,
                    admission_number,
                    upi_lin,
                    nin_passport,
                    photo,
                    first_name,
                    middle_name,
                    last_name,
                    preferred_name,
                    gender,
                    date_of_birth,
                    nationality,
                    religion,
                    primary_language,
                    academic_level,
                    class_id,
                    stream_id,
                    boarding_status,
                    house_id,
                    prefectship_role,
                    enrollment_status,
                    date_joined,
                    date_left,
                    medical_conditions,
                    allergies,
                    disabilities,
                    special_needs,
                    guardian_name,
                    guardian_relationship,
                    guardian_country,
                    guardian_country_code,
                    guardian_phone,
                    guardian_alt_phone,
                    guardian_email
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");

            $stmt->execute([
                $userId,
                $admissionNumber,
                $upiLin,
                $ninPassport,
                $photoPath,
                $firstName,
                $middleName,
                $lastName,
                $preferredName,
                $gender,
                $dateOfBirth,
                $nationality,
                $religion,
                $primaryLanguage,
                $academicLevel,
                $classId,
                $streamId,
                $boardingStatus,
                $houseId,
                $prefectshipRole,
                $enrollmentStatus,
                $dateJoined,
                $dateLeft,
                $medicalConditions,
                $allergies,
                $disabilities,
                $specialNeeds,
                $guardianName,
                $guardianRelationship,
                $guardianCountry,
                $guardianCountryCode,
                $guardianPhone,
                $guardianAltPhone,
                $guardianEmail,
            ]);

            $studentId = (int) $pdo->lastInsertId();

            if (!empty($validSubjectIds)) {
                $subjectStmt = $pdo->prepare("
                    INSERT IGNORE INTO student_subjects (user_id, student_id, subject_id)
                    VALUES (?, ?, ?)
                ");

                foreach ($validSubjectIds as $subjectId) {
                    $subjectStmt->execute([$userId, $studentId, $subjectId]);
                }
            }

            $pdo->commit();

            json_out([
                'ok' => true,
                'message' => 'Student record saved successfully.',
                'student_id' => $studentId,
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $msg = $e->getCode() === '23000'
                ? 'That admission number already exists.'
                : 'Could not save the student record.';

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
    <title>School Loft - Add Student</title>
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

        .form-input:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        .section-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
            padding: 1.25rem;
            margin-bottom: 1.5rem;
        }

        .section-title {
            font-size: 0.75rem;
            font-weight: 800;
            text-transform: uppercase;
            color: #0d9488;
            letter-spacing: 0.08em;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e5e7eb;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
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

        .country-dropdown {
            position: absolute;
            z-index: 60;
            margin-top: 0.35rem;
            width: 100%;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            box-shadow: 0 12px 24px -12px rgba(0,0,0,0.18);
            overflow: hidden;
        }

        .country-list {
            max-height: 16rem;
            overflow-y: auto;
        }

        .country-item {
            padding: 0.55rem 0.75rem;
            font-size: 0.85rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }

        .country-item:hover {
            background: #f0fdfa;
        }

        .subject-box {
            border: 1px solid #e5e7eb;
            border-radius: 0.65rem;
            padding: 0.75rem;
            background: #f9fafb;
        }

        .subject-item {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            padding: 0.45rem 0.5rem;
            border-radius: 0.5rem;
            font-size: 0.85rem;
            cursor: pointer;
        }

        .subject-item:hover {
            background: #f0fdfa;
        }

        .subject-item input {
            width: 1rem;
            height: 1rem;
            accent-color: #0d9488;
        }

        #crop-canvas {
            touch-action: none;
            cursor: move;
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
                    <span class="text-primary opacity-100">Add</span> Student
                </h2>
                <p class="text-sm text-gray-500 mt-1">Register a new student and fill in comprehensive profile details</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button type="button" onclick="resetStudentForm()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-refresh-line text-base text-gray-500"></i> Clear Form
                </button>

                <button type="button" onclick="document.getElementById('student-form').requestSubmit()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-save-3-line text-lg"></i> Save Record
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="students.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">View Students</a>
            <a href="add_student.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Add Student</a>
            <a href="houses.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Houses Management</a>
            <a href="attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Attendance Logs</a>
            <a href="disciplinary.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Disciplinary</a>
            <a href="alumni.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Alumni Records</a>
        </nav>

        <form id="student-form" class="animate-fade-in-up">
            <?= $csrfField ?>
            <input type="hidden" name="photo_data" id="photo-data" value="">

            <!-- Profile Photo -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-user-smile-line"></i> Profile Photo</h3>

                <div class="flex flex-col md:flex-row md:items-center gap-6">
                    <div class="w-32 h-32 rounded-xl border border-gray-200 bg-gray-50 overflow-hidden flex items-center justify-center shrink-0">
                        <img id="photo-preview" src="../global/default.jpg" alt="Student photo preview" class="w-full h-full object-cover">
                    </div>

                    <div>
                        <button type="button" onclick="document.getElementById('photo-input').click()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                            <i class="ri-upload-2-line"></i> Upload Photo
                        </button>
                        <input type="file" id="photo-input" accept="image/png,image/jpeg,image/webp" class="hidden">
                        <p class="text-xs text-gray-400 mt-2">Square crop is applied before saving. Max size 2MB.</p>
                    </div>
                </div>
            </section>

            <!-- Official Identifiers -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-id-card-line"></i> Official Identifiers</h3>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="form-group">
                        <label class="form-label">Admission Number *</label>
                        <input type="text" name="admission_number" required class="form-input" placeholder="e.g. ADM-001">
                    </div>

                    <div class="form-group">
                        <label class="form-label">UPI / LIN</label>
                        <input type="text" name="upi_lin" class="form-input" placeholder="e.g. UPI-123456">
                    </div>

                    <div class="form-group">
                        <label class="form-label">NIN / Passport Number</label>
                        <input type="text" name="nin_passport" class="form-input" placeholder="e.g. CM82938491X / A123456">
                    </div>
                </div>
            </section>

            <!-- Personal Details -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-user-6-line"></i> Personal Details</h3>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div class="form-group">
                        <label class="form-label">First Name *</label>
                        <input type="text" name="first_name" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Middle Name</label>
                        <input type="text" name="middle_name" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Last Name *</label>
                        <input type="text" name="last_name" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Preferred Name (Nickname)</label>
                        <input type="text" name="preferred_name" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Gender *</label>
                        <select name="gender" required class="form-input">
                            <option value="">Select Gender</option>
                            <option value="MALE">Male</option>
                            <option value="FEMALE">Female</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Date of Birth *</label>
                        <input type="date" name="date_of_birth" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Nationality *</label>
                        <div class="relative" id="nationality-wrap">
                            <input
                                type="text"
                                id="nationality-search"
                                class="form-input"
                                placeholder="Search country..."
                                autocomplete="off"
                                value="Uganda"
                            >
                            <input type="hidden" name="nationality" id="nationality-value" value="Uganda">

                            <div id="nationality-dropdown" class="country-dropdown hidden">
                                <div id="nationality-list" class="country-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Religion</label>
                        <select name="religion" class="form-input">
                            <option value="">Select Religion</option>
                            <option value="Catholic">Catholic</option>
                            <option value="Anglican">Anglican (C.O.U)</option>
                            <option value="Muslim">Muslim</option>
                            <option value="Pentecostal">Pentecostal / Born Again</option>
                            <option value="Seventh-day Adventist">Seventh-day Adventist</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Primary Language</label>
                        <input type="text" name="primary_language" class="form-input" placeholder="e.g. Luganda">
                    </div>
                </div>
            </section>

            <!-- Academic & Enrollment Details -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-graduation-cap-line"></i> Academic & Enrollment Details</h3>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div class="form-group">
                        <label class="form-label">Academic Level *</label>
                        <select name="academic_level" id="f-academic_level" required class="form-input">
                            <option value="">Select Level</option>
                            <option value="NURSERY">Nursery / Early Childhood</option>
                            <option value="PRIMARY">Primary School</option>
                            <option value="OLEVEL">O-Level (Lower Secondary)</option>
                            <option value="ALEVEL">A-Level (Upper Secondary)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Class Allocation</label>
                        <select name="class_id" id="f-class_id" class="form-input">
                            <option value="">Select Class</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Stream</label>
                        <select name="stream_id" id="f-stream_id" class="form-input">
                            <option value="">Select Stream</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Boarding Status *</label>
                        <select name="boarding_status" required class="form-input">
                            <option value="DAY">Day Scholar</option>
                            <option value="BOARDING">Boarding Scholar</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">House Allocation</label>
                        <select name="house_id" id="f-house_id" class="form-input">
                            <option value="">Select House</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Prefectship / Leadership Role</label>
                        <input type="text" name="prefectship_role" class="form-input" placeholder="e.g. Class Monitor">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Enrollment Status *</label>
                        <select name="enrollment_status" required class="form-input">
                            <option value="ACTIVE">Active</option>
                            <option value="SUSPENDED">Suspended</option>
                            <option value="TRANSFERRED">Transferred</option>
                            <option value="EXPELLED">Expelled</option>
                            <option value="ALUMNI">Alumni / Graduated</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Date Joined</label>
                        <input type="date" name="date_joined" id="f-date_joined" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Date Left</label>
                        <input type="date" name="date_left" class="form-input">
                    </div>
                </div>
            </section>

            <!-- Subject Offering & Enrollment -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-book-3-line"></i> Subject Offering & Enrollment</h3>

                <div id="subject-rules" class="text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 rounded-lg p-3 mb-4 hidden"></div>
                <div id="subject-container" class="text-sm text-gray-500">Please select an Academic Level above to configure subjects.</div>
            </section>

            <!-- Health & Special Needs -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-heart-pulse-line"></i> Health & Special Needs</h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Medical Conditions</label>
                        <input type="text" name="medical_conditions" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Allergies</label>
                        <input type="text" name="allergies" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Disabilities</label>
                        <input type="text" name="disabilities" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Special Educational Needs</label>
                        <input type="text" name="special_needs" class="form-input">
                    </div>
                </div>
            </section>

            <!-- Parent / Guardian Information -->
            <section class="section-card">
                <h3 class="section-title"><i class="ri-parent-line"></i> Parent / Guardian Information</h3>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div class="form-group">
                        <label class="form-label">Guardian Name *</label>
                        <input type="text" name="guardian_name" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Relationship to Student *</label>
                        <select name="guardian_relationship" required class="form-input">
                            <option value="Father">Father</option>
                            <option value="Mother">Mother</option>
                            <option value="Guardian">Guardian</option>
                            <option value="Sibling">Sibling</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Primary Phone *</label>

                        <div class="flex gap-2">
                            <div class="relative w-52 shrink-0" id="phone-wrap">
                                <button type="button" id="phone-country-button" class="form-input flex items-center justify-between gap-2">
                                    <span class="flex items-center gap-2 min-w-0">
                                        <img id="phone-flag" src="https://flagcdn.com/w20/ug.png" class="w-5 h-4 object-cover rounded-sm" onerror="this.style.display='none'">
                                        <span id="phone-code-label" class="font-mono font-bold">+256</span>
                                    </span>
                                    <i class="ri-arrow-down-s-line"></i>
                                </button>

                                <input type="hidden" name="guardian_country_code" id="phone-code-value" value="+256">
                                <input type="hidden" name="guardian_country" id="phone-country-value" value="Uganda">

                                <div id="phone-dropdown" class="country-dropdown hidden w-72">
                                    <div class="p-2 border-b border-gray-200">
                                        <input type="text" id="phone-search" class="form-input" placeholder="Search country..." autocomplete="off">
                                    </div>
                                    <div id="phone-list" class="country-list"></div>
                                </div>
                            </div>

                            <input type="tel" name="guardian_phone" required class="form-input" placeholder="770 000 000">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Alternative Phone</label>
                        <input type="tel" name="guardian_alt_phone" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="guardian_email" class="form-input">
                    </div>
                </div>
            </section>

            <div id="student-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg p-3"></div>

            <div class="flex justify-end gap-3 pb-8">
                <button type="button" onclick="resetStudentForm()" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Discard Changes</button>
                <button type="submit" id="save-student-btn" class="px-6 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Student Record</button>
            </div>
        </form>
    </main>

    <!-- Crop Modal -->
    <div id="crop-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-crop-line"></i> Square Crop Photo
                </h3>
                <button type="button" onclick="closeModal('crop-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6">
                <canvas id="crop-canvas" width="288" height="288" class="w-full h-auto border border-gray-200 rounded-lg bg-gray-100"></canvas>

                <div class="mt-4">
                    <label class="form-label">Zoom</label>
                    <input type="range" id="crop-zoom" min="100" max="350" value="100" class="w-full accent-primary">
                </div>

                <p class="text-xs text-gray-500 mt-3">Drag the image to position it. The final photo will be cropped to a square.</p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('crop-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="button" onclick="applyCrop()" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Crop Photo</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let classes = [];
        let streams = [];
        let houses = [];
        let subjects = [];
        let countries = [];

        let currentSubjectMax = 9;

        const FALLBACK_COUNTRIES = [
            { name: 'Uganda', code: 'UG', dial: '+256', flag: 'https://flagcdn.com/w20/ug.png' },
            { name: 'Kenya', code: 'KE', dial: '+254', flag: 'https://flagcdn.com/w20/ke.png' },
            { name: 'Tanzania', code: 'TZ', dial: '+255', flag: 'https://flagcdn.com/w20/tz.png' },
            { name: 'Rwanda', code: 'RW', dial: '+250', flag: 'https://flagcdn.com/w20/rw.png' },
            { name: 'South Sudan', code: 'SS', dial: '+211', flag: 'https://flagcdn.com/w20/ss.png' },
            { name: 'Burundi', code: 'BI', dial: '+257', flag: 'https://flagcdn.com/w20/bi.png' },
            { name: 'DR Congo', code: 'CD', dial: '+243', flag: 'https://flagcdn.com/w20/cd.png' },
            { name: 'Ethiopia', code: 'ET', dial: '+251', flag: 'https://flagcdn.com/w20/et.png' },
            { name: 'Nigeria', code: 'NG', dial: '+234', flag: 'https://flagcdn.com/w20/ng.png' },
            { name: 'Ghana', code: 'GH', dial: '+233', flag: 'https://flagcdn.com/w20/gh.png' },
            { name: 'South Africa', code: 'ZA', dial: '+27', flag: 'https://flagcdn.com/w20/za.png' },
            { name: 'United Kingdom', code: 'GB', dial: '+44', flag: 'https://flagcdn.com/w20/gb.png' },
            { name: 'United States', code: 'US', dial: '+1', flag: 'https://flagcdn.com/w20/us.png' },
            { name: 'Canada', code: 'CA', dial: '+1', flag: 'https://flagcdn.com/w20/ca.png' },
            { name: 'United Arab Emirates', code: 'AE', dial: '+971', flag: 'https://flagcdn.com/w20/ae.png' }
        ];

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

        /* ---------------------------------------------------------------
           Meta loading
        --------------------------------------------------------------- */

        async function loadMeta() {
            const data = await api('meta');

            if (!data.ok) {
                toast(data.error || 'Could not load form data.', true);
                return;
            }

            classes = data.classes;
            streams = data.streams;
            houses = data.houses;
            subjects = data.subjects;

            populateClassSelect();
            populateStreamSelect();
            populateHouseSelect();
            renderSubjectSelection();
        }

        function populateClassSelect() {
            const select = document.getElementById('f-class_id');
            const current = select.value;

            select.innerHTML = '<option value="">Select Class</option>' +
                classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

            select.value = current;
        }

        function populateStreamSelect() {
            const classId = document.getElementById('f-class_id').value;
            const select = document.getElementById('f-stream_id');
            const current = select.value;

            select.innerHTML = '<option value="">Select Stream</option>';

            const selectedClass = classes.find(c => String(c.id) === String(classId));

            if (!selectedClass || String(selectedClass.no_stream) === '1') {
                select.disabled = true;
                select.value = '';
                return;
            }

            select.disabled = false;

            const classStreams = streams.filter(s => String(s.class_id) === String(classId));

            select.innerHTML += classStreams
                .map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`)
                .join('');

            select.value = current;
        }

        function populateHouseSelect() {
            const select = document.getElementById('f-house_id');
            const current = select.value;

            select.innerHTML = '<option value="">Select House</option>' +
                houses.map(h => `<option value="${h.id}">${escapeHtml(h.name)}</option>`).join('');

            select.value = current;
        }

        /* ---------------------------------------------------------------
           Countries API + searchable selectors
        --------------------------------------------------------------- */

        async function loadCountries() {
            try {
                const res = await fetch('https://restcountries.com/v3.1/all?fields=name,idd,flags,cca2');
                if (!res.ok) throw new Error('Country API failed');

                const data = await res.json();

                countries = data.map(c => ({
                    name: c.name?.common || '',
                    code: (c.cca2 || '').toLowerCase(),
                    dial: (c.idd?.root || '') + (c.idd?.suffixes?.[0] || ''),
                    flag: c.flags?.png || c.flags?.svg || ''
                })).filter(c => c.name && c.dial);
            } catch (err) {
                countries = FALLBACK_COUNTRIES.slice();
            }

            countries.sort((a, b) => a.name.localeCompare(b.name));

            if (!countries.some(c => c.name === 'Uganda')) {
                countries.unshift({
                    name: 'Uganda',
                    code: 'UG',
                    dial: '+256',
                    flag: 'https://flagcdn.com/w20/ug.png'
                });
            }

            initNationalitySelect();
            initPhoneCountrySelect();
            setDefaultCountries();
        }

        function setDefaultCountries() {
            const uganda = countries.find(c => c.name === 'Uganda') || countries[0];

            selectNationality(uganda.name);
            setPhoneCountry(uganda);
        }

        function initNationalitySelect() {
            const search = document.getElementById('nationality-search');
            const dropdown = document.getElementById('nationality-dropdown');
            const list = document.getElementById('nationality-list');

            search.addEventListener('focus', () => {
                renderNationalityList(search.value);
                dropdown.classList.remove('hidden');
            });

            search.addEventListener('input', () => {
                document.getElementById('nationality-value').value = search.value;
                renderNationalityList(search.value);
                dropdown.classList.remove('hidden');
            });

            list.addEventListener('click', (e) => {
                const item = e.target.closest('[data-name]');
                if (!item) return;

                selectNationality(item.dataset.name);
                dropdown.classList.add('hidden');
            });
        }

        function renderNationalityList(filter = '') {
            const list = document.getElementById('nationality-list');
            const term = filter.trim().toLowerCase();

            const filtered = countries.filter(c => c.name.toLowerCase().includes(term)).slice(0, 80);

            if (!filtered.length) {
                list.innerHTML = '<div class="px-3 py-2 text-xs text-gray-400">No matching country found</div>';
                return;
            }

            list.innerHTML = filtered.map(c => `
                <div class="country-item" data-name="${escapeHtml(c.name)}">
                    <span>${escapeHtml(c.name)}</span>
                    <span class="text-xs text-gray-400 font-mono">${escapeHtml(c.dial)}</span>
                </div>
            `).join('');
        }

        function selectNationality(name) {
            document.getElementById('nationality-search').value = name;
            document.getElementById('nationality-value').value = name;
        }

        function initPhoneCountrySelect() {
            const button = document.getElementById('phone-country-button');
            const dropdown = document.getElementById('phone-dropdown');
            const search = document.getElementById('phone-search');
            const list = document.getElementById('phone-list');

            button.addEventListener('click', (e) => {
                e.stopPropagation();
                renderPhoneList(search.value);
                dropdown.classList.toggle('hidden');
                if (!dropdown.classList.contains('hidden')) {
                    setTimeout(() => search.focus(), 50);
                }
            });

            dropdown.addEventListener('click', (e) => {
                e.stopPropagation();
            });

            search.addEventListener('input', () => {
                renderPhoneList(search.value);
            });

            list.addEventListener('click', (e) => {
                const item = e.target.closest('[data-name]');
                if (!item) return;

                const country = countries.find(c => c.name === item.dataset.name);
                if (!country) return;

                setPhoneCountry(country);
                dropdown.classList.add('hidden');
            });
        }

        function renderPhoneList(filter = '') {
            const list = document.getElementById('phone-list');
            const term = filter.trim().toLowerCase();

            const filtered = countries.filter(c => c.name.toLowerCase().includes(term)).slice(0, 80);

            if (!filtered.length) {
                list.innerHTML = '<div class="px-3 py-2 text-xs text-gray-400">No matching country found</div>';
                return;
            }

            list.innerHTML = filtered.map(c => `
                <div class="country-item" data-name="${escapeHtml(c.name)}">
                    <span class="flex items-center gap-2 min-w-0">
                        <img src="${escapeHtml(c.flag)}" class="w-5 h-4 object-cover rounded-sm" onerror="this.style.display='none'">
                        <span class="truncate">${escapeHtml(c.name)}</span>
                    </span>
                    <span class="text-xs text-gray-400 font-mono">${escapeHtml(c.dial)}</span>
                </div>
            `).join('');
        }

        function setPhoneCountry(country) {
            if (!country) return;

            const flag = document.getElementById('phone-flag');
            flag.src = country.flag;
            flag.style.display = country.flag ? 'inline-block' : 'none';

            document.getElementById('phone-code-label').textContent = country.dial;
            document.getElementById('phone-code-value').value = country.dial;
            document.getElementById('phone-country-value').value = country.name;
        }

        document.addEventListener('click', (e) => {
            if (!e.target.closest('#nationality-wrap')) {
                document.getElementById('nationality-dropdown').classList.add('hidden');
            }

            if (!e.target.closest('#phone-wrap')) {
                document.getElementById('phone-dropdown').classList.add('hidden');
            }
        });

        /* ---------------------------------------------------------------
           Photo crop
        --------------------------------------------------------------- */

        const CROP_SIZE = 288;
        const OUTPUT_SIZE = 512;

        let cropImage = null;
        let cropScale = 1;
        let cropMinScale = 1;
        let cropOffset = { x: 0, y: 0 };
        let cropDragging = false;
        let cropStart = { x: 0, y: 0 };
        let cropOffsetStart = { x: 0, y: 0 };

        const cropCanvas = document.getElementById('crop-canvas');
        const cropCtx = cropCanvas.getContext('2d');
        const cropZoom = document.getElementById('crop-zoom');

        document.getElementById('photo-input').addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;

            if (!file.type.match(/image\/(png|jpeg|jpg|webp)/)) {
                toast('Please select a JPG, PNG, or WEBP image.', true);
                this.value = '';
                return;
            }

            const reader = new FileReader();

            reader.onload = (e) => {
                openCropModal(e.target.result);
            };

            reader.readAsDataURL(file);
            this.value = '';
        });

        function openCropModal(dataUrl) {
            cropImage = new Image();

            cropImage.onload = () => {
                cropMinScale = Math.max(CROP_SIZE / cropImage.width, CROP_SIZE / cropImage.height);
                cropScale = cropMinScale;

                cropOffset = {
                    x: (CROP_SIZE - cropImage.width * cropScale) / 2,
                    y: (CROP_SIZE - cropImage.height * cropScale) / 2
                };

                cropZoom.value = 100;
                drawCrop();
                openModal('crop-modal');
            };

            cropImage.src = dataUrl;
        }

        function clampCropOffset() {
            const w = cropImage.width * cropScale;
            const h = cropImage.height * cropScale;

            cropOffset.x = Math.min(0, Math.max(CROP_SIZE - w, cropOffset.x));
            cropOffset.y = Math.min(0, Math.max(CROP_SIZE - h, cropOffset.y));
        }

        function drawCrop() {
            cropCtx.clearRect(0, 0, CROP_SIZE, CROP_SIZE);
            cropCtx.fillStyle = '#f3f4f6';
            cropCtx.fillRect(0, 0, CROP_SIZE, CROP_SIZE);

            if (!cropImage) return;

            cropCtx.drawImage(
                cropImage,
                cropOffset.x,
                cropOffset.y,
                cropImage.width * cropScale,
                cropImage.height * cropScale
            );
        }

        cropZoom.addEventListener('input', () => {
            if (!cropImage) return;

            const factor = Number(cropZoom.value) / 100;
            const newScale = cropMinScale * factor;

            const cx = CROP_SIZE / 2;
            const cy = CROP_SIZE / 2;

            const imgX = (cx - cropOffset.x) / cropScale;
            const imgY = (cy - cropOffset.y) / cropScale;

            cropScale = newScale;

            cropOffset.x = cx - imgX * cropScale;
            cropOffset.y = cy - imgY * cropScale;

            clampCropOffset();
            drawCrop();
        });

        cropCanvas.addEventListener('pointerdown', (e) => {
            if (!cropImage) return;

            cropDragging = true;
            cropStart = { x: e.clientX, y: e.clientY };
            cropOffsetStart = { ...cropOffset };
            cropCanvas.setPointerCapture(e.pointerId);
        });

        cropCanvas.addEventListener('pointermove', (e) => {
            if (!cropDragging || !cropImage) return;

            const rect = cropCanvas.getBoundingClientRect();
            const scaleX = CROP_SIZE / rect.width;
            const scaleY = CROP_SIZE / rect.height;

            cropOffset.x = cropOffsetStart.x + (e.clientX - cropStart.x) * scaleX;
            cropOffset.y = cropOffsetStart.y + (e.clientY - cropStart.y) * scaleY;

            clampCropOffset();
            drawCrop();
        });

        cropCanvas.addEventListener('pointerup', () => {
            cropDragging = false;
        });

        cropCanvas.addEventListener('pointercancel', () => {
            cropDragging = false;
        });

        function applyCrop() {
            if (!cropImage) return;

            const output = document.createElement('canvas');
            output.width = OUTPUT_SIZE;
            output.height = OUTPUT_SIZE;

            const outCtx = output.getContext('2d');
            const ratio = OUTPUT_SIZE / CROP_SIZE;

            outCtx.drawImage(
                cropImage,
                cropOffset.x * ratio,
                cropOffset.y * ratio,
                cropImage.width * cropScale * ratio,
                cropImage.height * cropScale * ratio
            );

            const dataUrl = output.toDataURL('image/jpeg', 0.9);

            document.getElementById('photo-data').value = dataUrl;
            document.getElementById('photo-preview').src = dataUrl;

            closeModal('crop-modal');
        }

        /* ---------------------------------------------------------------
           Subjects
        --------------------------------------------------------------- */

        function renderSubjectSelection() {
            const level = document.getElementById('f-academic_level').value;
            const container = document.getElementById('subject-container');
            const rules = document.getElementById('subject-rules');

            container.innerHTML = '';
            rules.classList.add('hidden');
            rules.textContent = '';

            if (!level) {
                container.innerHTML = 'Please select an Academic Level above to configure subjects.';
                return;
            }

            const levelSubjects = subjects.filter(s => s.academic_level === level);

            if (!levelSubjects.length) {
                container.innerHTML = 'No subjects have been configured for this academic level yet. Please add subjects first.';
                return;
            }

            rules.classList.remove('hidden');

            if (level === 'OLEVEL') {
                const compulsory = levelSubjects.filter(s => s.compulsoriness === 'COMPULSORY');
                const electives = levelSubjects.filter(s => s.compulsoriness !== 'COMPULSORY');

                currentSubjectMax = Math.max(9, compulsory.length);

                rules.textContent = `O-Level Subject Rule: Minimum 7 subjects and Maximum ${currentSubjectMax} subjects. Compulsory subjects from your subject list are locked.`;

                container.innerHTML = `
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="subject-box">
                            <h4 class="text-xs font-bold uppercase text-gray-500 mb-3">Compulsory Subjects (${compulsory.length})</h4>
                            ${
                                compulsory.length
                                    ? compulsory.map(s => `
                                        <div class="subject-item opacity-70 cursor-not-allowed">
                                            <input type="checkbox" checked disabled>
                                            <input type="hidden" name="subject_ids[]" value="${s.id}">
                                            <span>${escapeHtml(s.title)} <span class="text-gray-400">(${escapeHtml(s.short_code)})</span></span>
                                        </div>
                                    `).join('')
                                    : '<p class="text-xs text-gray-400">No compulsory subjects found.</p>'
                            }
                        </div>

                        <div class="subject-box">
                            <h4 class="text-xs font-bold uppercase text-gray-500 mb-3">Elective / Optional Subjects</h4>
                            ${
                                electives.length
                                    ? electives.map(s => `
                                        <label class="subject-item">
                                            <input type="checkbox" name="subject_ids[]" value="${s.id}" data-group="elective">
                                            <span>${escapeHtml(s.title)} <span class="text-gray-400">(${escapeHtml(s.short_code)})</span></span>
                                        </label>
                                    `).join('')
                                    : '<p class="text-xs text-gray-400">No elective subjects found.</p>'
                            }
                        </div>
                    </div>

                    <div id="subject-count" class="text-xs font-bold text-gray-500 mt-3"></div>
                `;
            }

            if (level === 'ALEVEL') {
                const principal = levelSubjects.filter(s => s.compulsoriness !== 'SUBSIDIARY');
                const subsidiary = levelSubjects.filter(s => s.compulsoriness === 'SUBSIDIARY');

                currentSubjectMax = 5;

                rules.textContent = 'A-Level Subject Rule: Must select exactly 3 Principal Subjects and 2 Subsidiary Subjects. Principal subjects are all non-subsidiary subjects in your subject list.';

                container.innerHTML = `
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="subject-box">
                            <h4 class="text-xs font-bold uppercase text-gray-500 mb-3">Principal Subjects (Select Exactly 3)</h4>
                            ${
                                principal.length
                                    ? principal.map(s => `
                                        <label class="subject-item">
                                            <input type="checkbox" name="subject_ids[]" value="${s.id}" data-group="principal">
                                            <span>${escapeHtml(s.title)} <span class="text-gray-400">(${escapeHtml(s.short_code)})</span></span>
                                        </label>
                                    `).join('')
                                    : '<p class="text-xs text-gray-400">No principal subjects found.</p>'
                            }
                        </div>

                        <div class="subject-box">
                            <h4 class="text-xs font-bold uppercase text-gray-500 mb-3">Subsidiary Subjects (Select Exactly 2)</h4>
                            ${
                                subsidiary.length
                                    ? subsidiary.map(s => `
                                        <label class="subject-item">
                                            <input type="checkbox" name="subject_ids[]" value="${s.id}" data-group="subsidiary">
                                            <span>${escapeHtml(s.title)} <span class="text-gray-400">(${escapeHtml(s.short_code)})</span></span>
                                        </label>
                                    `).join('')
                                    : '<p class="text-xs text-gray-400">No subsidiary subjects found.</p>'
                            }
                        </div>
                    </div>

                    <div id="subject-count" class="text-xs font-bold text-gray-500 mt-3"></div>
                `;
            }

            if (level === 'PRIMARY' || level === 'NURSERY') {
                currentSubjectMax = levelSubjects.length;

                rules.textContent = 'Primary & Nursery Curriculum: Select the subjects offered by this student.';

                container.innerHTML = `
                    <div class="flex justify-between items-center gap-3 mb-3">
                        <div class="text-xs font-bold uppercase text-gray-500">Available Subjects</div>
                        <button type="button" onclick="selectAllCompulsorySubjects()" class="text-xs font-bold text-primary hover:underline">
                            Select All Compulsory Subjects
                        </button>
                    </div>

                    <div class="subject-box">
                        ${
                            levelSubjects.map(s => `
                                <label class="subject-item">
                                    <input
                                        type="checkbox"
                                        name="subject_ids[]"
                                        value="${s.id}"
                                        data-group="general"
                                        data-compulsory="${s.compulsoriness === 'COMPULSORY' ? '1' : '0'}"
                                        ${s.compulsoriness === 'COMPULSORY' ? 'checked' : ''}
                                    >
                                    <span>
                                        ${escapeHtml(s.title)}
                                        <span class="text-gray-400">(${escapeHtml(s.short_code)})</span>
                                        ${s.compulsoriness === 'COMPULSORY' ? '<span class="ml-1 text-[10px] font-bold uppercase text-emerald-600">Compulsory</span>' : ''}
                                    </span>
                                </label>
                            `).join('')
                        }
                    </div>

                    <div id="subject-count" class="text-xs font-bold text-gray-500 mt-3"></div>
                `;
            }

            updateSubjectCounts();
        }

        function getSelectedSubjectIds() {
            const ids = new Set();

            document.querySelectorAll('#subject-container input[name="subject_ids[]"]').forEach(input => {
                if (input.type === 'hidden' || input.checked) {
                    ids.add(String(input.value));
                }
            });

            return [...ids];
        }

        function updateSubjectCounts() {
            const level = document.getElementById('f-academic_level').value;
            const countEl = document.getElementById('subject-count');

            if (!countEl) return;

            if (level === 'OLEVEL') {
                const selected = getSelectedSubjectIds().length;
                countEl.textContent = `Selected: ${selected} / maximum ${currentSubjectMax}`;
            }

            if (level === 'ALEVEL') {
                const principal = document.querySelectorAll('#subject-container input[data-group="principal"]:checked').length;
                const subsidiary = document.querySelectorAll('#subject-container input[data-group="subsidiary"]:checked').length;
                countEl.textContent = `Principal: ${principal}/3 • Subsidiary: ${subsidiary}/2`;
            }

            if (level === 'PRIMARY' || level === 'NURSERY') {
                const selected = getSelectedSubjectIds().length;
                countEl.textContent = `Selected: ${selected}`;
            }
        }

        function handleSubjectChange(checkbox) {
            const level = document.getElementById('f-academic_level').value;

            if (level === 'OLEVEL') {
                const selected = getSelectedSubjectIds();

                if (selected.length > currentSubjectMax) {
                    checkbox.checked = false;
                    toast(`Maximum of ${currentSubjectMax} O-Level subjects allowed.`, true);
                }
            }

            if (level === 'ALEVEL') {
                const group = checkbox.dataset.group;
                const max = group === 'principal' ? 3 : 2;
                const checked = document.querySelectorAll(`#subject-container input[data-group="${group}"]:checked`).length;

                if (checked > max) {
                    checkbox.checked = false;
                    toast(`You can only select ${max} ${group} subjects.`, true);
                }
            }

            updateSubjectCounts();
        }

        function selectAllCompulsorySubjects() {
            document.querySelectorAll('#subject-container input[data-compulsory="1"]').forEach(input => {
                input.checked = true;
            });

            updateSubjectCounts();
        }

        function validateSubjects() {
            const level = document.getElementById('f-academic_level').value;
            const levelSubjects = subjects.filter(s => s.academic_level === level);

            if (!levelSubjects.length) {
                return true;
            }

            if (level === 'OLEVEL') {
                const selected = getSelectedSubjectIds().length;

                if (selected < 7 || selected > currentSubjectMax) {
                    toast(`O-Level students must select between 7 and ${currentSubjectMax} subjects.`, true);
                    return false;
                }
            }

            if (level === 'ALEVEL') {
                const principal = document.querySelectorAll('#subject-container input[data-group="principal"]:checked').length;
                const subsidiary = document.querySelectorAll('#subject-container input[data-group="subsidiary"]:checked').length;

                if (principal !== 3 || subsidiary !== 2) {
                    toast('A-Level students must select exactly 3 principal subjects and 2 subsidiary subjects.', true);
                    return false;
                }
            }

            return true;
        }

        document.getElementById('subject-container').addEventListener('change', (e) => {
            if (e.target.matches('input[type="checkbox"]')) {
                handleSubjectChange(e.target);
            }
        });

        document.getElementById('f-academic_level').addEventListener('change', renderSubjectSelection);
        document.getElementById('f-class_id').addEventListener('change', populateStreamSelect);

        /* ---------------------------------------------------------------
           Form submission / reset
        --------------------------------------------------------------- */

        document.getElementById('student-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const errorBox = document.getElementById('student-error');
            const submitBtn = document.getElementById('save-student-btn');

            errorBox.classList.add('hidden');

            if (!validateSubjects()) {
                return;
            }

            const form = e.currentTarget;
            const fd = new FormData(form);

            const original = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = 'Saving...';

            const data = await api('create', { body: fd });

            submitBtn.disabled = false;
            submitBtn.innerHTML = original;

            if (!data.ok) {
                errorBox.textContent = data.error || 'Could not save student record.';
                errorBox.classList.remove('hidden');
                toast(data.error || 'Could not save student record.', true);
                return;
            }

            toast(data.message || 'Student record saved successfully.');
            resetStudentForm();
        });

        function resetStudentForm() {
            const form = document.getElementById('student-form');
            form.reset();

            document.getElementById('photo-data').value = '';
            document.getElementById('photo-preview').src = '../global/default.jpg';
            document.getElementById('student-error').classList.add('hidden');
            document.getElementById('f-date_joined').value = new Date().toISOString().split('T')[0];

            if (countries.length) {
                setDefaultCountries();
            }

            populateStreamSelect();
            renderSubjectSelection();
        }

        /* ---------------------------------------------------------------
           Init
        --------------------------------------------------------------- */

        document.addEventListener('DOMContentLoaded', async () => {
            document.getElementById('f-date_joined').value = new Date().toISOString().split('T')[0];

            await Promise.all([
                loadMeta(),
                loadCountries()
            ]);
        });
    </script>
</body>
</html>