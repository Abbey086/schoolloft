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

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       DOWNLOAD IMPORT TEMPLATE
    --------------------------------------------------------------------- */
    if ($action === 'template') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="student_import_template.csv"');

        echo "\xEF\xBB\xBF";

        $out = fopen('php://output', 'w');

        fputcsv($out, [
            'admission_number',
            'upi_lin',
            'nin_passport',
            'first_name',
            'middle_name',
            'last_name',
            'preferred_name',
            'gender',
            'date_of_birth',
            'nationality',
            'religion',
            'primary_language',
            'academic_level',
            'class_name',
            'stream_name',
            'boarding_status',
            'house_name',
            'prefectship_role',
            'enrollment_status',
            'date_joined',
            'subject_codes',
            'guardian_name',
            'guardian_relationship',
            'guardian_country_code',
            'guardian_country',
            'guardian_phone',
            'guardian_alt_phone',
            'guardian_email',
            'medical_conditions',
            'allergies',
            'disabilities',
            'special_needs',
        ]);

        fputcsv($out, [
            'ADM/2026/001',
            'UPI/123456',
            'CM82938491X',
            'Sarah',
            '',
            'Akello',
            'Sara',
            'FEMALE',
            '2009-04-12',
            'Uganda',
            'Catholic',
            'Luganda',
            'OLEVEL',
            'Senior 3',
            'North',
            'BOARDING',
            'Lumumba House',
            'Class Monitor',
            'ACTIVE',
            '2026-02-01',
            'ENG;MTC;BIO;CHE;PHY;HIS;GEO;AGR',
            'John Akello',
            'Father',
            '+256',
            'Uganda',
            '770000000',
            '780000000',
            'parent@example.com',
            '',
            '',
            '',
            '',
        ]);

        fputcsv($out, [
            'ADM/2026/002',
            '',
            '',
            'Ivan',
            '',
            'Kasozi',
            '',
            'MALE',
            '2008-09-30',
            'Kenya',
            'Anglican',
            'English',
            'ALEVEL',
            'Senior 5',
            'Sciences',
            'DAY',
            'Muteesa House',
            '',
            'ACTIVE',
            '2026-02-01',
            'PHY;CHE;BIO;GP;SM',
            'Mary Kasozi',
            'Mother',
            '+254',
            'Kenya',
            '720000000',
            '',
            '',
            'Asthma',
            'Peanuts',
            '',
            '',
        ]);

        fclose($out);
        exit;
    }

    /* ---------------------------------------------------------------------
       LIST STUDENTS
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        $students = [];
        $classes = [];
        $streams = [];
        $houses = [];
        $subjects = [];
        $studentSubjectMap = [];

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM students
                WHERE user_id = ?
                ORDER BY created_at DESC, last_name ASC, first_name ASC
            ");
            $stmt->execute([$userId]);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $students = [];
        }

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
                SELECT id, title, short_code, academic_level, compulsoriness
                FROM subjects
                WHERE user_id = ?
                ORDER BY title ASC
            ");
            $stmt->execute([$userId]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $subjects = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT ss.student_id, ss.subject_id
                FROM student_subjects ss
                JOIN students s ON s.id = ss.student_id AND s.user_id = ss.user_id
                WHERE ss.user_id = ?
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $sid = (int) $row['student_id'];
                $studentSubjectMap[$sid][] = (int) $row['subject_id'];
            }
        } catch (PDOException $e) {
            $studentSubjectMap = [];
        }

        $classMap = [];
        foreach ($classes as $class) {
            $classMap[(int) $class['id']] = $class['name'];
        }

        $streamMap = [];
        foreach ($streams as $stream) {
            $streamMap[(int) $stream['id']] = $stream['name'];
        }

        $houseMap = [];
        foreach ($houses as $house) {
            $houseMap[(int) $house['id']] = $house['name'];
        }

        foreach ($students as &$student) {
            $student['class_name'] = $classMap[(int) ($student['class_id'] ?? 0)] ?? null;
            $student['stream_name'] = $streamMap[(int) ($student['stream_id'] ?? 0)] ?? null;
            $student['house_name'] = $houseMap[(int) ($student['house_id'] ?? 0)] ?? null;
            $student['subject_ids'] = $studentSubjectMap[(int) $student['id']] ?? [];
        }
        unset($student);

        json_out([
            'ok' => true,
            'students' => $students,
            'classes' => $classes,
            'streams' => $streams,
            'houses' => $houses,
            'subjects' => $subjects,
        ]);
    }

    /* ---------------------------------------------------------------------
       QUICK UPDATE STUDENT ALLOCATION / STATUS
    --------------------------------------------------------------------- */
    if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $classId = ($_POST['class_id'] ?? '') !== '' ? (int) $_POST['class_id'] : null;
        $streamId = ($_POST['stream_id'] ?? '') !== '' ? (int) $_POST['stream_id'] : null;
        $houseId = ($_POST['house_id'] ?? '') !== '' ? (int) $_POST['house_id'] : null;
        $boardingStatus = strtoupper(str_field($_POST, 'boarding_status', 'DAY'));
        $enrollmentStatus = strtoupper(str_field($_POST, 'enrollment_status', 'ACTIVE'));
        $prefectshipRole = str_field($_POST, 'prefectship_role') !== '' ? str_field($_POST, 'prefectship_role') : null;

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid student.'], 422);
        }

        if (!in_array($boardingStatus, ['DAY', 'BOARDING'], true)) {
            $boardingStatus = 'DAY';
        }

        if (!in_array($enrollmentStatus, ['ACTIVE', 'SUSPENDED', 'TRANSFERRED', 'EXPELLED', 'ALUMNI'], true)) {
            $enrollmentStatus = 'ACTIVE';
        }

        $own = $pdo->prepare("SELECT id FROM students WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);
        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Student not found.'], 404);
        }

        if ($classId !== null) {
            try {
                $stmt = $pdo->prepare("SELECT id, no_stream FROM classes WHERE id = ? AND user_id = ?");
                $stmt->execute([$classId, $userId]);
                $class = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$class) {
                    $classId = null;
                    $streamId = null;
                } elseif ((int) $class['no_stream'] === 1) {
                    $streamId = null;
                }
            } catch (PDOException $e) {
                $classId = null;
                $streamId = null;
            }
        } else {
            $streamId = null;
        }

        if ($streamId !== null) {
            try {
                $stmt = $pdo->prepare("SELECT id, class_id FROM class_streams WHERE id = ? AND user_id = ?");
                $stmt->execute([$streamId, $userId]);
                $stream = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$stream || ($classId !== null && (int) $stream['class_id'] !== $classId)) {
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

        try {
            $stmt = $pdo->prepare("
                UPDATE students SET
                    class_id = ?,
                    stream_id = ?,
                    house_id = ?,
                    boarding_status = ?,
                    enrollment_status = ?,
                    prefectship_role = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([
                $classId,
                $streamId,
                $houseId,
                $boardingStatus,
                $enrollmentStatus,
                $prefectshipRole,
                $id,
                $userId,
            ]);

            json_out(['ok' => true, 'message' => 'Student record updated.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not update student record.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE STUDENT
    --------------------------------------------------------------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid student.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM students WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);

        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Student not found.'], 404);
        }

        try {
            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare("DELETE FROM student_subjects WHERE student_id = ? AND user_id = ?");
                $stmt->execute([$id, $userId]);
            } catch (PDOException $e) {
                // student_subjects may not exist.
            }

            $stmt = $pdo->prepare("DELETE FROM students WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);

            $pdo->commit();

            json_out(['ok' => true, 'message' => 'Student deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not delete student.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       BULK IMPORT
    --------------------------------------------------------------------- */
    if ($action === 'import' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        if (empty($_FILES['import_file']['tmp_name'])) {
            json_out(['ok' => false, 'error' => 'Please choose a CSV file to import.'], 422);
        }

        $fileName = (string) ($_FILES['import_file']['name'] ?? '');
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($extension, ['csv', 'txt'], true)) {
            json_out([
                'ok' => false,
                'error' => 'Only CSV files are supported. If you are using Excel, choose “Save As → CSV UTF-8”.',
            ], 422);
        }

        $updateExisting = isset($_POST['update_existing']);

        $handle = fopen($_FILES['import_file']['tmp_name'], 'r');
        if (!$handle) {
            json_out(['ok' => false, 'error' => 'Could not read the uploaded file.'], 422);
        }

        $header = fgetcsv($handle, 0, ',', '"', "\\");
        if (!$header) {
            fclose($handle);
            json_out(['ok' => false, 'error' => 'The CSV file appears to be empty.'], 422);
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(fn($h) => strtolower(trim((string) $h)), $header);

        $required = ['admission_number', 'first_name', 'last_name', 'gender', 'academic_level'];
        $missing = array_diff($required, $header);

        if (!empty($missing)) {
            fclose($handle);
            json_out([
                'ok' => false,
                'error' => 'Missing required columns: ' . implode(', ', $missing),
            ], 422);
        }

        /* Preload lookup data */
        $classMap = [];
        try {
            $stmt = $pdo->prepare("SELECT id, name, no_stream FROM classes WHERE user_id = ?");
            $stmt->execute([$userId]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $classMap[strtolower($row['name'])] = [
                    'id' => (int) $row['id'],
                    'no_stream' => (int) $row['no_stream'],
                ];
            }
        } catch (PDOException $e) {
            $classMap = [];
        }

        $streamMap = [];
        try {
            $stmt = $pdo->prepare("SELECT id, class_id, name FROM class_streams WHERE user_id = ?");
            $stmt->execute([$userId]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = ((int) $row['class_id']) . '|' . strtolower($row['name']);
                $streamMap[$key] = (int) $row['id'];
            }
        } catch (PDOException $e) {
            $streamMap = [];
        }

        $houseMap = [];
        try {
            $stmt = $pdo->prepare("SELECT id, name FROM houses WHERE user_id = ?");
            $stmt->execute([$userId]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $houseMap[strtolower($row['name'])] = (int) $row['id'];
            }
        } catch (PDOException $e) {
            $houseMap = [];
        }

        $subjectLookup = [];
        $subjectInfo = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, academic_level, compulsoriness
                FROM subjects
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $level = $row['academic_level'];
                $id = (int) $row['id'];

                $subjectLookup[$level][strtoupper((string) $row['short_code'])] = $id;
                $subjectLookup[$level][strtoupper((string) $row['title'])] = $id;

                $subjectInfo[$id] = [
                    'academic_level' => $level,
                    'compulsoriness' => $row['compulsoriness'],
                ];
            }
        } catch (PDOException $e) {
            $subjectLookup = [];
            $subjectInfo = [];
        }

        $stats = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'subject_warnings' => 0,
            'errors' => [],
        ];

        $line = 1;

        while (($data = fgetcsv($handle, 0, ',', '"', "\\")) !== false) {
            $line++;

            if (count(array_filter($data, fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($header as $i => $col) {
                $row[$col] = trim((string) ($data[$i] ?? ''));
            }

            try {
                $admissionNumber = $row['admission_number'] ?? '';
                $firstName = $row['first_name'] ?? '';
                $lastName = $row['last_name'] ?? '';
                $gender = strtoupper($row['gender'] ?? '');
                $academicLevel = strtoupper($row['academic_level'] ?? '');

                if ($admissionNumber === '' || $firstName === '' || $lastName === '') {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: admission_number, first_name and last_name are required.";
                    continue;
                }

                if (!in_array($gender, ['MALE', 'FEMALE'], true)) {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: gender must be MALE or FEMALE.";
                    continue;
                }

                if (!in_array($academicLevel, allowed_student_levels(), true)) {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: academic_level must be NURSERY, PRIMARY, OLEVEL or ALEVEL.";
                    continue;
                }

                $middleName = ($row['middle_name'] ?? '') !== '' ? $row['middle_name'] : null;
                $preferredName = ($row['preferred_name'] ?? '') !== '' ? $row['preferred_name'] : null;
                $upiLin = ($row['upi_lin'] ?? '') !== '' ? $row['upi_lin'] : null;
                $ninPassport = ($row['nin_passport'] ?? '') !== '' ? $row['nin_passport'] : null;

                $dateOfBirth = ($row['date_of_birth'] ?? '') !== '' ? $row['date_of_birth'] : null;
                if ($dateOfBirth !== null && !DateTime::createFromFormat('Y-m-d', $dateOfBirth)) {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: date_of_birth must be YYYY-MM-DD.";
                    continue;
                }

                $nationality = ($row['nationality'] ?? '') !== '' ? $row['nationality'] : 'Uganda';
                $religion = ($row['religion'] ?? '') !== '' ? $row['religion'] : null;
                $primaryLanguage = ($row['primary_language'] ?? '') !== '' ? $row['primary_language'] : null;

                $boardingStatus = strtoupper($row['boarding_status'] ?? 'DAY');
                if (!in_array($boardingStatus, ['DAY', 'BOARDING'], true)) {
                    $boardingStatus = 'DAY';
                }

                $enrollmentStatus = strtoupper($row['enrollment_status'] ?? 'ACTIVE');
                if (!in_array($enrollmentStatus, ['ACTIVE', 'SUSPENDED', 'TRANSFERRED', 'EXPELLED', 'ALUMNI'], true)) {
                    $enrollmentStatus = 'ACTIVE';
                }

                $dateJoined = ($row['date_joined'] ?? '') !== '' ? $row['date_joined'] : date('Y-m-d');
                if (!DateTime::createFromFormat('Y-m-d', $dateJoined)) {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: date_joined must be YYYY-MM-DD.";
                    continue;
                }

                $dateLeft = ($row['date_left'] ?? '') !== '' ? $row['date_left'] : null;
                if ($dateLeft !== null && !DateTime::createFromFormat('Y-m-d', $dateLeft)) {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: date_left must be YYYY-MM-DD.";
                    continue;
                }

                $className = strtolower($row['class_name'] ?? '');
                $streamName = strtolower($row['stream_name'] ?? '');
                $houseName = strtolower($row['house_name'] ?? '');

                $classId = null;
                $streamId = null;
                $houseId = null;

                if ($className !== '' && isset($classMap[$className])) {
                    $classId = $classMap[$className]['id'];

                    if ($streamName !== '' && (int) $classMap[$className]['no_stream'] !== 1) {
                        $streamKey = $classId . '|' . $streamName;
                        $streamId = $streamMap[$streamKey] ?? null;
                    }
                }

                if ($houseName !== '' && isset($houseMap[$houseName])) {
                    $houseId = $houseMap[$houseName];
                }

                $prefectshipRole = ($row['prefectship_role'] ?? '') !== '' ? $row['prefectship_role'] : null;

                $guardianName = ($row['guardian_name'] ?? '') !== '' ? $row['guardian_name'] : 'Unknown';
                $guardianRelationship = ($row['guardian_relationship'] ?? '') !== '' ? $row['guardian_relationship'] : 'Guardian';
                $guardianCountryCode = ($row['guardian_country_code'] ?? '') !== '' ? $row['guardian_country_code'] : '+256';
                $guardianCountry = ($row['guardian_country'] ?? '') !== '' ? $row['guardian_country'] : 'Uganda';
                $guardianPhone = ($row['guardian_phone'] ?? '') !== '' ? $row['guardian_phone'] : '';
                $guardianAltPhone = ($row['guardian_alt_phone'] ?? '') !== '' ? $row['guardian_alt_phone'] : null;
                $guardianEmail = ($row['guardian_email'] ?? '') !== '' ? $row['guardian_email'] : null;

                if ($guardianPhone === '') {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: guardian_phone is required.";
                    continue;
                }

                if ($guardianEmail !== null && !filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) {
                    $stats['skipped']++;
                    $stats['errors'][] = "Row {$line}: guardian_email is invalid.";
                    continue;
                }

                $medicalConditions = ($row['medical_conditions'] ?? '') !== '' ? $row['medical_conditions'] : null;
                $allergies = ($row['allergies'] ?? '') !== '' ? $row['allergies'] : null;
                $disabilities = ($row['disabilities'] ?? '') !== '' ? $row['disabilities'] : null;
                $specialNeeds = ($row['special_needs'] ?? '') !== '' ? $row['special_needs'] : null;

                /* Subjects */
                $subjectCodesRaw = $row['subject_codes'] ?? '';
                $subjectIds = [];

                if ($subjectCodesRaw !== '') {
                    $codes = preg_split('/[;|]/', $subjectCodesRaw);

                    foreach ($codes as $code) {
                        $code = strtoupper(trim((string) $code));
                        if ($code === '') {
                            continue;
                        }

                        if (isset($subjectLookup[$academicLevel][$code])) {
                            $subjectIds[] = $subjectLookup[$academicLevel][$code];
                        }
                    }

                    $subjectIds = array_values(array_unique($subjectIds));

                    if (!empty($subjectIds)) {
                        if ($academicLevel === 'ALEVEL') {
                            $principal = 0;
                            $subsidiary = 0;

                            foreach ($subjectIds as $sid) {
                                if (($subjectInfo[$sid]['compulsoriness'] ?? '') === 'SUBSIDIARY') {
                                    $subsidiary++;
                                } else {
                                    $principal++;
                                }
                            }

                            if ($principal !== 3 || $subsidiary !== 2) {
                                $stats['subject_warnings']++;
                            }
                        }

                        if ($academicLevel === 'OLEVEL') {
                            if (count($subjectIds) < 7 || count($subjectIds) > 9) {
                                $stats['subject_warnings']++;
                            }
                        }
                    }
                }

                /* Existing student? */
                $stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ? AND admission_number = ?");
                $stmt->execute([$userId, $admissionNumber]);
                $existingId = (int) $stmt->fetchColumn();

                if ($existingId > 0 && !$updateExisting) {
                    $stats['skipped']++;
                    continue;
                }

                if ($existingId > 0) {
                    $stmt = $pdo->prepare("
                        UPDATE students SET
                            admission_number = ?,
                            upi_lin = ?,
                            nin_passport = ?,
                            first_name = ?,
                            middle_name = ?,
                            last_name = ?,
                            preferred_name = ?,
                            gender = ?,
                            date_of_birth = ?,
                            nationality = ?,
                            religion = ?,
                            primary_language = ?,
                            academic_level = ?,
                            class_id = ?,
                            stream_id = ?,
                            boarding_status = ?,
                            house_id = ?,
                            prefectship_role = ?,
                            enrollment_status = ?,
                            date_joined = ?,
                            date_left = ?,
                            medical_conditions = ?,
                            allergies = ?,
                            disabilities = ?,
                            special_needs = ?,
                            guardian_name = ?,
                            guardian_relationship = ?,
                            guardian_country = ?,
                            guardian_country_code = ?,
                            guardian_phone = ?,
                            guardian_alt_phone = ?,
                            guardian_email = ?
                        WHERE id = ? AND user_id = ?
                    ");

                    $stmt->execute([
                        $admissionNumber,
                        $upiLin,
                        $ninPassport,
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
                        $existingId,
                        $userId,
                    ]);

                    $studentId = $existingId;
                    $stats['updated']++;

                    if (!empty($subjectIds)) {
                        $stmt = $pdo->prepare("DELETE FROM student_subjects WHERE user_id = ? AND student_id = ?");
                        $stmt->execute([$userId, $studentId]);
                    }
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO students (
                            user_id,
                            admission_number,
                            upi_lin,
                            nin_passport,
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
                            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                        )
                    ");

                    $stmt->execute([
                        $userId,
                        $admissionNumber,
                        $upiLin,
                        $ninPassport,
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
                    $stats['created']++;
                }

                if (!empty($subjectIds)) {
                    $stmt = $pdo->prepare("
                        INSERT IGNORE INTO student_subjects (user_id, student_id, subject_id)
                        VALUES (?, ?, ?)
                    ");

                    foreach ($subjectIds as $subjectId) {
                        $stmt->execute([$userId, $studentId, $subjectId]);
                    }
                }
            } catch (PDOException $e) {
                $stats['skipped']++;
                $msg = $e->getCode() === '23000'
                    ? 'Duplicate admission number.'
                    : 'Database error.';
                $stats['errors'][] = "Row {$line}: {$msg}";
            }
        }

        fclose($handle);

        json_out([
            'ok' => true,
            'message' => sprintf(
                'Import completed: %d created, %d updated, %d skipped, %d subject warnings.',
                $stats['created'],
                $stats['updated'],
                $stats['skipped'],
                $stats['subject_warnings']
            ),
            'stats' => $stats,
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
    <title>School Loft - Student Management</title>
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
                    <span class="text-primary opacity-100">Student</span> Management
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage enrollments, view student records, and oversee house allocations</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button onclick="openModal('import-modal')" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-upload-cloud-2-line text-base text-gray-500"></i> Bulk Import
                </button>

                <a href="add_student.php" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-user-add-line text-lg"></i> Register New Student
                </a>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="students.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">View Students</a>
            <a href="add_student.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Student</a>
            <a href="houses.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Houses Management</a>
            <a href="attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Attendance Logs</a>
            <a href="disciplinary.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Disciplinary</a>
            <a href="alumni.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Alumni Records</a>
        </nav>

        <!-- Search / Filters -->
        <div class="bg-white p-4 rounded-t-lg shadow-sm border-t border-l border-r border-gray-200 animate-fade-in-up">
            <div class="flex flex-col xl:flex-row gap-3 xl:items-center">
                <div class="flex-1 relative">
                    <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                    <input
                        type="text"
                        id="search-input"
                        placeholder="Search by name, admission number, class, house, nationality, guardian, subject..."
                        class="w-full pl-9 pr-4 py-2 border rounded text-sm bg-gray-50 focus:outline-none focus:border-primary"
                    >
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-2 xl:w-auto">
                    <select id="filter-class" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Classes</option>
                    </select>

                    <select id="filter-house" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Houses</option>
                    </select>

                    <select id="filter-status" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Statuses</option>
                        <option value="ACTIVE">Active</option>
                        <option value="SUSPENDED">Suspended</option>
                        <option value="TRANSFERRED">Transferred</option>
                        <option value="EXPELLED">Expelled</option>
                        <option value="ALUMNI">Alumni</option>
                    </select>

                    <button onclick="showAllFilters()" class="px-3 py-2 border rounded text-sm bg-white hover:bg-gray-50 transition-colors">Show All</button>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap justify-between items-center gap-3">
                <button onclick="toggleAdvancedFilters()" class="text-xs font-bold text-primary flex items-center gap-1">
                    <i class="ri-filter-3-line"></i> Advanced Filters
                    <i id="advanced-caret" class="ri-arrow-down-s-line"></i>
                </button>

                <div id="filtered-summary" class="text-xs font-bold text-gray-500"></div>
            </div>

            <div id="advanced-filters" class="hidden mt-4 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                <select id="filter-level" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Academic Levels</option>
                    <option value="NURSERY">Nursery</option>
                    <option value="PRIMARY">Primary</option>
                    <option value="OLEVEL">O-Level</option>
                    <option value="ALEVEL">A-Level</option>
                </select>

                <select id="filter-gender" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Genders</option>
                    <option value="MALE">Male</option>
                    <option value="FEMALE">Female</option>
                </select>

                <select id="filter-boarding" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Boarding / Day</option>
                    <option value="DAY">Day Scholar</option>
                    <option value="BOARDING">Boarding Scholar</option>
                </select>

                <select id="filter-subject" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Subjects</option>
                </select>

                <select id="filter-nationality" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Student Nationalities</option>
                    <option value="UGANDA">Uganda Only</option>
                    <option value="NOT_UGANDA">Not Uganda</option>
                </select>

                <select id="filter-guardian-country" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Parent / Guardian Countries</option>
                    <option value="UGANDA">Parents from Uganda</option>
                    <option value="NOT_UGANDA">Parents not from Uganda</option>
                </select>

                <select id="filter-has-class" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Has Class? All</option>
                    <option value="YES">Has Class</option>
                    <option value="NO">No Class</option>
                </select>

                <select id="filter-has-house" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Has House? All</option>
                    <option value="YES">Has House</option>
                    <option value="NO">No House</option>
                </select>

                <select id="filter-has-email" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Guardian Email? All</option>
                    <option value="YES">Has Email</option>
                    <option value="NO">No Email</option>
                </select>

                <select id="filter-has-medical" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Medical Info? All</option>
                    <option value="YES">Has Medical Info</option>
                    <option value="NO">No Medical Info</option>
                </select>

                <input type="date" id="filter-date-from" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary" title="Joined From">
                <input type="date" id="filter-date-to" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary" title="Joined To">
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-b-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
            <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm font-black uppercase text-gray-700">Student Directory</div>

                <div class="flex items-center gap-3">
                    <div class="text-xs text-gray-500 font-bold">
                        Total Found: <span id="total-found" class="text-primary">0</span>
                    </div>

                    <button onclick="window.print()" class="text-xs font-bold border border-gray-300 rounded px-3 py-1.5 bg-white hover:bg-gray-50 transition-colors flex items-center gap-1">
                        <i class="ri-printer-line"></i> Print List
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-12 text-center">#</th>
                            <th class="py-3 px-4 min-w-56">Student Info</th>
                            <th class="py-3 px-4">Admission No</th>
                            <th class="py-3 px-4">Class & Stream</th>
                            <th class="py-3 px-4 min-w-56">Combination / Electives</th>
                            <th class="py-3 px-4">House</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 w-24 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="student-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td colspan="8" class="py-8 text-center text-gray-400 text-sm">Loading students&hellip;</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-gray-50 border-t border-gray-200 p-4 flex flex-wrap items-center justify-between gap-3 text-xs text-gray-500">
                <div id="pagination-summary">Showing 0 of 0 student records</div>
                <div class="flex items-center gap-1" id="pagination-controls"></div>
            </div>
        </div>
    </main>

    <!-- Modal: Bulk Import -->
    <div id="import-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-3xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-upload-cloud-2-line"></i> Import Student Roster
                </h3>
                <button type="button" onclick="closeModal('import-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-y-auto">
                <div class="mb-4 bg-teal-50 border border-teal-200 rounded-lg p-4 text-sm text-teal-900">
                    <h4 class="font-bold mb-2">Bulk Import Instructions</h4>
                    <ol class="list-decimal pl-5 space-y-1 text-xs">
                        <li>Download the CSV template below and fill it in.</li>
                        <li>Required columns: <span class="font-mono font-bold">admission_number, first_name, last_name, gender, academic_level</span>.</li>
                        <li>If using Excel, save the file as <span class="font-bold">CSV UTF-8</span>.</li>
                        <li>Use <span class="font-mono font-bold">YYYY-MM-DD</span> for all dates.</li>
                        <li>Subject codes should be separated by semicolons, e.g. <span class="font-mono font-bold">ENG;MTC;BIO</span>.</li>
                        <li>For A-Level, provide exactly 3 principal subjects and 2 subsidiary subjects where possible.</li>
                        <li>For O-Level, provide compulsory subjects plus chosen electives.</li>
                        <li>Class, stream, and house names must already exist in the system.</li>
                        <li>Check “Update existing students” to overwrite records with matching admission numbers.</li>
                    </ol>
                </div>

                <form id="import-form" class="space-y-4">
                    <?= $csrfField ?>

                    <div class="border border-dashed border-gray-300 rounded-lg p-6 text-center bg-gray-50">
                        <input type="file" name="import_file" id="import-file" accept=".csv,.txt" required class="text-sm">
                        <p class="text-xs text-gray-400 mt-2">Accepts CSV files exported from Excel or Google Sheets.</p>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-gray-700 font-medium">
                        <input type="checkbox" name="update_existing" value="1" class="rounded text-primary focus:ring-primary h-4 w-4">
                        Update existing students by admission number
                    </label>

                    <div id="import-error" class="hidden text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>
                    <div id="import-result" class="hidden text-sm rounded p-3 border"></div>

                    <div class="flex flex-wrap justify-end gap-3 pt-4 border-t border-gray-100">
                        <a href="?action=template" class="px-4 py-2 border rounded text-sm text-gray-700 font-medium hover:bg-gray-50 transition-colors flex items-center gap-1">
                            <i class="ri-download-line"></i> Download Template
                        </a>

                        <button type="button" onclick="closeModal('import-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>

                        <button type="submit" id="import-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm flex items-center gap-1">
                            <i class="ri-upload-2-line"></i> Upload & Process
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: View Student -->
    <div id="view-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-user-line"></i> Student Dossier
                </h3>
                <button type="button" onclick="closeModal('view-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-y-auto space-y-3 text-sm" id="view-modal-body"></div>

            <div class="px-6 pb-6 flex justify-end gap-3">
                <button type="button" onclick="closeModal('view-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
                <button type="button" id="view-edit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Edit Allocation</button>
            </div>
        </div>
    </div>

    <!-- Modal: Quick Edit -->
    <div id="edit-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-edit-line"></i> Quick Edit Student
                </h3>
                <button type="button" onclick="closeModal('edit-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="edit-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="edit-id" value="">

                <div id="edit-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="text-xs font-bold uppercase text-gray-500">Class</label>
                        <select name="class_id" id="edit-class" class="form-input mt-1">
                            <option value="">No class</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-xs font-bold uppercase text-gray-500">Stream</label>
                        <select name="stream_id" id="edit-stream" class="form-input mt-1">
                            <option value="">No stream</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-xs font-bold uppercase text-gray-500">House</label>
                        <select name="house_id" id="edit-house" class="form-input mt-1">
                            <option value="">No house</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-xs font-bold uppercase text-gray-500">Boarding Status</label>
                        <select name="boarding_status" id="edit-boarding" class="form-input mt-1">
                            <option value="DAY">Day Scholar</option>
                            <option value="BOARDING">Boarding Scholar</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-xs font-bold uppercase text-gray-500">Enrollment Status</label>
                        <select name="enrollment_status" id="edit-status" class="form-input mt-1">
                            <option value="ACTIVE">Active</option>
                            <option value="SUSPENDED">Suspended</option>
                            <option value="TRANSFERRED">Transferred</option>
                            <option value="EXPELLED">Expelled</option>
                            <option value="ALUMNI">Alumni</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-xs font-bold uppercase text-gray-500">Prefectship Role</label>
                        <input type="text" name="prefectship_role" id="edit-prefectship" class="form-input mt-1">
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-6">
                    <button type="button" onclick="closeModal('edit-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="edit-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Delete -->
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
                    This will permanently remove the student record and subject assignments.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/fuse.js/7.0.0/fuse.min.js"></script>
    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let students = [];
        let classes = [];
        let streams = [];
        let houses = [];
        let subjects = [];
        let subjectMap = {};
        let fuse = null;

        let currentPage = 1;
        const PAGE_SIZE = 10;
        let lastFilteredList = [];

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

        function initials(name) {
            return (name || '')
                .trim()
                .split(/\s+/)
                .filter(Boolean)
                .slice(0, 2)
                .map(word => word[0].toUpperCase())
                .join('') || '?';
        }

        function formatDate(iso) {
            if (!iso) return '—';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d)) return escapeHtml(iso);
            return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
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
            const map = {
                NURSERY: 'Nursery',
                PRIMARY: 'Primary',
                OLEVEL: 'O-Level',
                ALEVEL: 'A-Level'
            };
            return map[level] || level;
        }

        function statusBadge(status) {
            const map = {
                ACTIVE: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                SUSPENDED: 'bg-amber-50 text-amber-700 border-amber-200',
                TRANSFERRED: 'bg-blue-50 text-blue-700 border-blue-200',
                EXPELLED: 'bg-red-50 text-red-700 border-red-200',
                ALUMNI: 'bg-gray-100 text-gray-600 border-gray-200'
            };

            const cls = map[status] || map.ALUMNI;

            return `<span class="badge border ${cls}">${escapeHtml(status)}</span>`;
        }

        function genderLabel(gender) {
            return gender === 'FEMALE' ? 'Female' : 'Male';
        }

        function countryEquals(value, target) {
            return String(value || '').trim().toLowerCase() === target.toLowerCase();
        }

        function isKnownNonUganda(value) {
            const v = String(value || '').trim();
            return v !== '' && v.toLowerCase() !== 'uganda';
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load students.', true);
                return;
            }

            students = data.students;
            classes = data.classes;
            streams = data.streams;
            houses = data.houses;
            subjects = data.subjects;

            subjectMap = {};
            subjects.forEach(s => {
                subjectMap[s.id] = s;
            });

            students = students.map(student => {
                student.subject_ids = student.subject_ids || [];
                student.subject_search = student.subject_ids.map(id => {
                    const subject = subjectMap[id];
                    return subject ? `${subject.title} ${subject.short_code}` : '';
                }).join(' ');

                student.full_name = [
                    student.first_name,
                    student.middle_name,
                    student.last_name
                ].filter(Boolean).join(' ');

                return student;
            });

            fuse = new Fuse(students, {
                keys: [
                    'first_name',
                    'middle_name',
                    'last_name',
                    'preferred_name',
                    'full_name',
                    'admission_number',
                    'upi_lin',
                    'nin_passport',
                    'class_name',
                    'stream_name',
                    'house_name',
                    'nationality',
                    'guardian_name',
                    'guardian_country',
                    'subject_search'
                ],
                threshold: 0.35,
                ignoreLocation: true,
            });

            populateFilterSelects();
            applyFilters();
        }

        function populateFilterSelects() {
            const classSelect = document.getElementById('filter-class');
            const currentClass = classSelect.value;
            classSelect.innerHTML = '<option value="">All Classes</option>' +
                classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
            classSelect.value = currentClass;

            const houseSelect = document.getElementById('filter-house');
            const currentHouse = houseSelect.value;
            houseSelect.innerHTML = '<option value="">All Houses</option>' +
                houses.map(h => `<option value="${h.id}">${escapeHtml(h.name)}</option>`).join('');
            houseSelect.value = currentHouse;

            const subjectSelect = document.getElementById('filter-subject');
            const currentSubject = subjectSelect.value;
            subjectSelect.innerHTML = '<option value="">All Subjects</option>' +
                subjects.map(s => `<option value="${s.id}">${escapeHtml(s.title)} (${escapeHtml(levelLabel(s.academic_level))})</option>`).join('');
            subjectSelect.value = currentSubject;

            const nationalities = [...new Set(students.map(s => s.nationality).filter(Boolean))].sort();
            const nationalitySelect = document.getElementById('filter-nationality');
            const currentNationality = nationalitySelect.value;

            nationalitySelect.innerHTML = `
                <option value="">All Student Nationalities</option>
                <option value="UGANDA">Uganda Only</option>
                <option value="NOT_UGANDA">Not Uganda</option>
                ${nationalities.map(n => `<option value="${escapeHtml(n)}">${escapeHtml(n)}</option>`).join('')}
            `;

            nationalitySelect.value = currentNationality;

            const guardianCountries = [...new Set(students.map(s => s.guardian_country).filter(Boolean))].sort();
            const guardianSelect = document.getElementById('filter-guardian-country');
            const currentGuardian = guardianSelect.value;

            guardianSelect.innerHTML = `
                <option value="">All Parent / Guardian Countries</option>
                <option value="UGANDA">Parents from Uganda</option>
                <option value="NOT_UGANDA">Parents not from Uganda</option>
                ${guardianCountries.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('')}
            `;

            guardianSelect.value = currentGuardian;

            populateEditSelects();
        }

        function populateEditSelects() {
            const editClass = document.getElementById('edit-class');
            editClass.innerHTML = '<option value="">No class</option>' +
                classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

            const editHouse = document.getElementById('edit-house');
            editHouse.innerHTML = '<option value="">No house</option>' +
                houses.map(h => `<option value="${h.id}">${escapeHtml(h.name)}</option>`).join('');
        }

        function populateEditStreams(classId, selectedStreamId = '') {
            const select = document.getElementById('edit-stream');
            select.innerHTML = '<option value="">No stream</option>';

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

            select.value = selectedStreamId;
        }

        /* ---------------------------------------------------------------
           Filters
        --------------------------------------------------------------- */

        function toggleAdvancedFilters() {
            const panel = document.getElementById('advanced-filters');
            const caret = document.getElementById('advanced-caret');

            panel.classList.toggle('hidden');
            caret.classList.toggle('ri-arrow-down-s-line');
            caret.classList.toggle('ri-arrow-up-s-line');
        }

        function showAllFilters() {
            document.getElementById('search-input').value = '';

            document.getElementById('filter-class').value = '';
            document.getElementById('filter-house').value = '';
            document.getElementById('filter-status').value = '';
            document.getElementById('filter-level').value = '';
            document.getElementById('filter-gender').value = '';
            document.getElementById('filter-boarding').value = '';
            document.getElementById('filter-subject').value = '';
            document.getElementById('filter-nationality').value = '';
            document.getElementById('filter-guardian-country').value = '';
            document.getElementById('filter-has-class').value = '';
            document.getElementById('filter-has-house').value = '';
            document.getElementById('filter-has-email').value = '';
            document.getElementById('filter-has-medical').value = '';
            document.getElementById('filter-date-from').value = '';
            document.getElementById('filter-date-to').value = '';

            applyFilters();
        }

        function applyFilters() {
            const term = document.getElementById('search-input').value.trim();

            const classId = document.getElementById('filter-class').value;
            const houseId = document.getElementById('filter-house').value;
            const status = document.getElementById('filter-status').value;
            const level = document.getElementById('filter-level').value;
            const gender = document.getElementById('filter-gender').value;
            const boarding = document.getElementById('filter-boarding').value;
            const subjectId = document.getElementById('filter-subject').value;
            const nationality = document.getElementById('filter-nationality').value;
            const guardianCountry = document.getElementById('filter-guardian-country').value;
            const hasClass = document.getElementById('filter-has-class').value;
            const hasHouse = document.getElementById('filter-has-house').value;
            const hasEmail = document.getElementById('filter-has-email').value;
            const hasMedical = document.getElementById('filter-has-medical').value;
            const dateFrom = document.getElementById('filter-date-from').value;
            const dateTo = document.getElementById('filter-date-to').value;

            let list = term
                ? fuse.search(term).map(r => r.item)
                : students.slice();

            if (classId) {
                list = list.filter(s => String(s.class_id || '') === String(classId));
            }

            if (houseId) {
                list = list.filter(s => String(s.house_id || '') === String(houseId));
            }

            if (status) {
                list = list.filter(s => s.enrollment_status === status);
            }

            if (level) {
                list = list.filter(s => s.academic_level === level);
            }

            if (gender) {
                list = list.filter(s => s.gender === gender);
            }

            if (boarding) {
                list = list.filter(s => s.boarding_status === boarding);
            }

            if (subjectId) {
                list = list.filter(s => (s.subject_ids || []).includes(Number(subjectId)));
            }

            if (nationality === 'UGANDA') {
                list = list.filter(s => countryEquals(s.nationality, 'Uganda'));
            } else if (nationality === 'NOT_UGANDA') {
                list = list.filter(s => isKnownNonUganda(s.nationality));
            } else if (nationality) {
                list = list.filter(s => countryEquals(s.nationality, nationality));
            }

            if (guardianCountry === 'UGANDA') {
                list = list.filter(s => countryEquals(s.guardian_country, 'Uganda'));
            } else if (guardianCountry === 'NOT_UGANDA') {
                list = list.filter(s => isKnownNonUganda(s.guardian_country));
            } else if (guardianCountry) {
                list = list.filter(s => countryEquals(s.guardian_country, guardianCountry));
            }

            if (hasClass === 'YES') {
                list = list.filter(s => !!s.class_id);
            } else if (hasClass === 'NO') {
                list = list.filter(s => !s.class_id);
            }

            if (hasHouse === 'YES') {
                list = list.filter(s => !!s.house_id);
            } else if (hasHouse === 'NO') {
                list = list.filter(s => !s.house_id);
            }

            if (hasEmail === 'YES') {
                list = list.filter(s => !!s.guardian_email);
            } else if (hasEmail === 'NO') {
                list = list.filter(s => !s.guardian_email);
            }

            if (hasMedical === 'YES') {
                list = list.filter(s => Boolean(
                    s.medical_conditions || s.allergies || s.disabilities || s.special_needs
                ));
            } else if (hasMedical === 'NO') {
                list = list.filter(s => !(
                    s.medical_conditions || s.allergies || s.disabilities || s.special_needs
                ));
            }

            if (dateFrom) {
                list = list.filter(s => s.date_joined && s.date_joined >= dateFrom);
            }

            if (dateTo) {
                list = list.filter(s => s.date_joined && s.date_joined <= dateTo);
            }

            currentPage = 1;
            renderResults(list);
        }

        let debounceTimer;
        function debouncedApplyFilters() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(applyFilters, 250);
        }

        /* ---------------------------------------------------------------
           Academic profile
        --------------------------------------------------------------- */

        function getStudentSubjects(student) {
            return (student.subject_ids || [])
                .map(id => subjectMap[id])
                .filter(Boolean);
        }

        function academicProfile(student) {
            const subs = getStudentSubjects(student);

            if (!subs.length) {
                return 'No subjects';
            }

            if (student.academic_level === 'ALEVEL') {
                const principal = subs.filter(s => s.compulsoriness !== 'SUBSIDIARY');
                const subsidiary = subs.filter(s => s.compulsoriness === 'SUBSIDIARY');

                const parts = [];

                if (principal.length) {
                    parts.push(principal.map(s => s.short_code).join('/'));
                }

                if (subsidiary.length) {
                    parts.push('Sub: ' + subsidiary.map(s => s.short_code).join(', '));
                }

                return parts.join(' + ') || 'A-Level subjects';
            }

            if (student.academic_level === 'OLEVEL') {
                const electives = subs.filter(s => s.compulsoriness !== 'COMPULSORY');

                if (electives.length) {
                    return 'Electives: ' + electives.map(s => s.short_code).join(', ');
                }

                return 'Core subjects';
            }

            return subs.map(s => s.short_code).join(', ');
        }

        /* ---------------------------------------------------------------
           Rendering
        --------------------------------------------------------------- */

        function renderResults(list) {
            lastFilteredList = list;

            const totalPages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
            currentPage = Math.min(currentPage, totalPages);

            const start = (currentPage - 1) * PAGE_SIZE;
            const pageItems = list.slice(start, start + PAGE_SIZE);

            renderTable(pageItems, start);
            renderPagination(list.length, totalPages);

            document.getElementById('total-found').textContent = list.length;
            document.getElementById('filtered-summary').textContent = `Filtered results: ${list.length} of ${students.length} total students`;
        }

        function renderTable(items, startIndex = 0) {
            const tbody = document.getElementById('student-tbody');

            if (!items.length) {
                tbody.innerHTML = '<tr><td colspan="8" class="py-8 text-center text-gray-400 text-sm">No students match your search or filters.</td></tr>';
                return;
            }

            tbody.innerHTML = items.map((s, idx) => {
                const avatar = s.photo
                    ? `<img src="${escapeHtml(s.photo)}" class="w-9 h-9 rounded-full object-cover border border-gray-200">`
                    : `<div class="w-9 h-9 rounded-full bg-teal-100 text-teal-800 border border-teal-200 flex items-center justify-center font-bold text-xs">${escapeHtml(initials(s.full_name))}</div>`;

                return `
                    <tr class="table-row-hover transition-colors">
                        <td class="py-3 px-4 text-center text-xs text-gray-400 font-bold">${startIndex + idx + 1}</td>

                        <td class="py-3 px-4">
                            <div class="flex items-center gap-3">
                                ${avatar}
                                <div>
                                    <div class="font-bold text-gray-900">${escapeHtml(s.full_name)}</div>
                                    <div class="text-xs text-gray-500">${genderLabel(s.gender)} • ${levelLabel(s.academic_level)}</div>
                                </div>
                            </div>
                        </td>

                        <td class="py-3 px-4 font-mono text-xs font-bold text-gray-600">${escapeHtml(s.admission_number)}</td>

                        <td class="py-3 px-4">
                            <div class="font-semibold text-gray-800">${escapeHtml(s.class_name || '—')}</div>
                            <div class="text-xs text-gray-500">${escapeHtml(s.stream_name || 'No stream')}</div>
                        </td>

                        <td class="py-3 px-4">
                            <div class="text-xs font-semibold text-gray-700">${escapeHtml(academicProfile(s))}</div>
                            <div class="text-[11px] text-gray-400 mt-0.5">${(s.subject_ids || []).length} subject(s)</div>
                        </td>

                        <td class="py-3 px-4">
                            <div class="text-sm font-semibold text-gray-800">${escapeHtml(s.house_name || '—')}</div>
                            <div class="text-xs text-gray-500">${s.boarding_status === 'BOARDING' ? 'Boarding' : 'Day'}</div>
                        </td>

                        <td class="py-3 px-4">${statusBadge(s.enrollment_status)}</td>

                        <td class="py-3 px-4">
                            <div class="flex items-center justify-center gap-1">
                                <a href="view_student.php?id=${s.id}" class="p-1 text-gray-400 hover:text-primary transition-colors" title="View">
                                    <i class="ri-eye-line text-lg"></i>
                                </a>

                                <button onclick="openEdit(${s.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="Edit">
                                    <i class="ri-edit-line text-lg"></i>
                                </button>

                                <button onclick="openDelete(${s.id})" class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Delete">
                                    <i class="ri-delete-bin-line text-lg"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderPagination(total, totalPages) {
            const start = total === 0 ? 0 : (currentPage - 1) * PAGE_SIZE + 1;
            const end = Math.min(currentPage * PAGE_SIZE, total);

            document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} student records`;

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
           View / Edit / Delete
        --------------------------------------------------------------- */

        function findStudent(id) {
            return students.find(s => String(s.id) === String(id));
        }

        function openView(id) {
            const s = findStudent(id);
            if (!s) return;

            const subs = getStudentSubjects(s);

            const rows = [
                ['Admission No', s.admission_number],
                ['Name', s.full_name],
                ['Preferred Name', s.preferred_name || '—'],
                ['Gender', genderLabel(s.gender)],
                ['Academic Level', levelLabel(s.academic_level)],
                ['Class', s.class_name || '—'],
                ['Stream', s.stream_name || '—'],
                ['House', s.house_name || '—'],
                ['Boarding Status', s.boarding_status === 'BOARDING' ? 'Boarding Scholar' : 'Day Scholar'],
                ['Status', statusBadge(s.enrollment_status)],
                ['Combination / Electives', academicProfile(s)],
                ['Subjects', subs.length ? subs.map(x => `${x.title} (${x.short_code})`).join(', ') : 'None'],
                ['Nationality', s.nationality || '—'],
                ['Guardian', s.guardian_name || '—'],
                ['Guardian Country', s.guardian_country || '—'],
                ['Guardian Phone', s.guardian_phone || '—'],
                ['Guardian Email', s.guardian_email || '—'],
                ['Date Joined', formatDate(s.date_joined)],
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

        function openEdit(id) {
            const s = findStudent(id);
            if (!s) return;

            document.getElementById('edit-error').classList.add('hidden');

            document.getElementById('edit-id').value = s.id;
            document.getElementById('edit-class').value = s.class_id || '';
            populateEditStreams(s.class_id || '', s.stream_id || '');
            document.getElementById('edit-house').value = s.house_id || '';
            document.getElementById('edit-boarding').value = s.boarding_status || 'DAY';
            document.getElementById('edit-status').value = s.enrollment_status || 'ACTIVE';
            document.getElementById('edit-prefectship').value = s.prefectship_role || '';

            openModal('edit-modal');
        }

        document.getElementById('edit-class').addEventListener('change', function () {
            populateEditStreams(this.value);
        });

        document.getElementById('edit-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const errorBox = document.getElementById('edit-error');
            const btn = document.getElementById('edit-submit');

            errorBox.classList.add('hidden');

            const fd = new FormData(form);
            const original = btn.innerHTML;

            btn.disabled = true;
            btn.innerHTML = 'Saving...';

            const data = await api('update', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                errorBox.textContent = data.error || 'Could not update student.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Student updated.');
            closeModal('edit-modal');
            await loadData();
        });

        function openDelete(id) {
            const s = findStudent(id);
            if (!s) return;

            document.getElementById('delete-id').value = s.id;
            document.getElementById('delete-label').textContent = s.full_name;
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
                errorBox.textContent = data.error || 'Could not delete student.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Student deleted.');
            closeModal('delete-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           Import
        --------------------------------------------------------------- */

        document.getElementById('import-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const errorBox = document.getElementById('import-error');
            const resultBox = document.getElementById('import-result');
            const btn = document.getElementById('import-submit');

            errorBox.classList.add('hidden');
            resultBox.classList.add('hidden');

            const fd = new FormData(form);
            const original = btn.innerHTML;

            btn.disabled = true;
            btn.innerHTML = 'Processing...';

            const data = await api('import', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                errorBox.textContent = data.error || 'Import failed.';
                errorBox.classList.remove('hidden');
                return;
            }

            const stats = data.stats || {};
            const errors = Array.isArray(stats.errors) ? stats.errors.slice(0, 20) : [];

            resultBox.className = 'text-sm rounded p-3 border bg-emerald-50 border-emerald-200 text-emerald-900';
            resultBox.innerHTML = `
                <div class="font-bold mb-1">${escapeHtml(data.message || 'Import completed.')}</div>
                ${errors.length ? `<ul class="list-disc pl-5 text-xs mt-2 space-y-1">${errors.map(err => `<li>${escapeHtml(err)}</li>`).join('')}</ul>` : ''}
                ${stats.subject_warnings ? `<div class="text-xs mt-2">Some subject combinations may not match the expected O-Level/A-Level rules.</div>` : ''}
            `;
            resultBox.classList.remove('hidden');

            document.getElementById('import-file').value = '';
            await loadData();
        });

        /* ---------------------------------------------------------------
           Wiring
        --------------------------------------------------------------- */

        document.getElementById('search-input').addEventListener('input', debouncedApplyFilters);
        document.getElementById('filter-class').addEventListener('change', applyFilters);
        document.getElementById('filter-house').addEventListener('change', applyFilters);
        document.getElementById('filter-status').addEventListener('change', applyFilters);
        document.getElementById('filter-level').addEventListener('change', applyFilters);
        document.getElementById('filter-gender').addEventListener('change', applyFilters);
        document.getElementById('filter-boarding').addEventListener('change', applyFilters);
        document.getElementById('filter-subject').addEventListener('change', applyFilters);
        document.getElementById('filter-nationality').addEventListener('change', applyFilters);
        document.getElementById('filter-guardian-country').addEventListener('change', applyFilters);
        document.getElementById('filter-has-class').addEventListener('change', applyFilters);
        document.getElementById('filter-has-house').addEventListener('change', applyFilters);
        document.getElementById('filter-has-email').addEventListener('change', applyFilters);
        document.getElementById('filter-has-medical').addEventListener('change', applyFilters);
        document.getElementById('filter-date-from').addEventListener('change', applyFilters);
        document.getElementById('filter-date-to').addEventListener('change', applyFilters);

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>