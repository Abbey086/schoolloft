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
$studentId = (int) ($_GET['id'] ?? 0);

/* =========================================================================
   HELPERS
========================================================================= */

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES);
}

function display_value($value): string
{
    if ($value === null || trim((string) $value) === '') {
        return '<span class="text-gray-400 font-medium">Not provided</span>';
    }

    return e($value);
}

function format_date(?string $value): string
{
    if (!$value) {
        return '';
    }

    $dt = DateTime::createFromFormat('Y-m-d', $value);

    if (!$dt) {
        try {
            $dt = new DateTime($value);
        } catch (Exception $e) {
            return $value;
        }
    }

    return $dt->format('d M Y');
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '';
    }

    try {
        $dt = new DateTime($value);
        return $dt->format('d M Y \a\t H:i');
    } catch (Exception $e) {
        return $value;
    }
}

function age_from_dob(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }

    try {
        $birth = new DateTime($dob);
        $today = new DateTime();
        return (int) $birth->diff($today)->y;
    } catch (Exception $e) {
        return null;
    }
}

function field(string $label, string $html): string
{
    return '
        <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
            <div class="text-[10px] font-bold uppercase tracking-wide text-gray-400 mb-1">' . e($label) . '</div>
            <div class="text-sm font-semibold text-gray-800 break-words">' . $html . '</div>
        </div>
    ';
}

function status_badge(string $status): string
{
    $labels = [
        'ACTIVE' => 'Active',
        'SUSPENDED' => 'Suspended',
        'TRANSFERRED' => 'Transferred',
        'EXPELLED' => 'Expelled',
        'ALUMNI' => 'Alumni',
    ];

    $classes = [
        'ACTIVE' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'SUSPENDED' => 'bg-amber-50 text-amber-700 border-amber-200',
        'TRANSFERRED' => 'bg-blue-50 text-blue-700 border-blue-200',
        'EXPELLED' => 'bg-red-50 text-red-700 border-red-200',
        'ALUMNI' => 'bg-gray-100 text-gray-600 border-gray-200',
    ];

    $label = $labels[$status] ?? ucfirst(strtolower($status));
    $class = $classes[$status] ?? $classes['ALUMNI'];

    return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-bold uppercase ' . $class . '">' . e($label) . '</span>';
}

function level_label(string $level): string
{
    $map = [
        'NURSERY' => 'Nursery',
        'PRIMARY' => 'Primary',
        'OLEVEL' => 'O-Level',
        'ALEVEL' => 'A-Level',
    ];

    return $map[$level] ?? $level;
}

function level_badge(string $level): string
{
    $classes = [
        'NURSERY' => 'bg-purple-50 text-purple-700 border-purple-200',
        'PRIMARY' => 'bg-blue-50 text-blue-700 border-blue-200',
        'OLEVEL' => 'bg-teal-50 text-teal-800 border-teal-200',
        'ALEVEL' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
    ];

    $class = $classes[$level] ?? 'bg-gray-100 text-gray-700 border-gray-200';

    return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-bold uppercase ' . $class . '">' . e(level_label($level)) . '</span>';
}

function boarding_badge(string $boarding): string
{
    if ($boarding === 'BOARDING') {
        return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-amber-50 text-amber-700 border-amber-200 text-[11px] font-bold uppercase">Boarding</span>';
    }

    return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-gray-100 text-gray-600 border-gray-200 text-[11px] font-bold uppercase">Day</span>';
}

function category_label(?string $category): string
{
    $map = [
        'SCIENCES' => 'Sciences',
        'HUMANITIES' => 'Humanities & Social Sciences',
        'LANGUAGES' => 'Languages',
        'VOCATIONAL' => 'Vocational / Practical',
        'MATHEMATICS' => 'Mathematics',
    ];

    return $map[$category] ?? ($category ?: 'General');
}

function subject_type_label(array $subject, string $studentLevel): string
{
    if ($studentLevel === 'ALEVEL') {
        return $subject['compulsoriness'] === 'SUBSIDIARY' ? 'Subsidiary' : 'Principal';
    }

    if ($studentLevel === 'OLEVEL') {
        return $subject['compulsoriness'] === 'COMPULSORY' ? 'Compulsory' : 'Elective';
    }

    $label = strtolower((string) $subject['compulsoriness']);
    return ucfirst($label) ?: 'Subject';
}

function subject_type_class(array $subject, string $studentLevel): string
{
    if ($studentLevel === 'ALEVEL') {
        return $subject['compulsoriness'] === 'SUBSIDIARY'
            ? 'bg-purple-50 text-purple-700 border-purple-200'
            : 'bg-indigo-50 text-indigo-700 border-indigo-200';
    }

    if ($studentLevel === 'OLEVEL') {
        return $subject['compulsoriness'] === 'COMPULSORY'
            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
            : 'bg-blue-50 text-blue-700 border-blue-200';
    }

    return 'bg-gray-100 text-gray-600 border-gray-200';
}

function combination_text(array $subjects, string $level): string
{
    if (empty($subjects)) {
        return '';
    }

    if ($level === 'ALEVEL') {
        $principal = [];
        $subsidiary = [];

        foreach ($subjects as $subject) {
            $code = $subject['short_code'] ?: $subject['title'];

            if ($subject['compulsoriness'] === 'SUBSIDIARY') {
                $subsidiary[] = $code;
            } else {
                $principal[] = $code;
            }
        }

        $parts = [];

        if (!empty($principal)) {
            $parts[] = implode('/', $principal);
        }

        if (!empty($subsidiary)) {
            $parts[] = 'Sub: ' . implode(', ', $subsidiary);
        }

        return implode(' + ', $parts);
    }

    if ($level === 'OLEVEL') {
        $electives = [];

        foreach ($subjects as $subject) {
            if ($subject['compulsoriness'] !== 'COMPULSORY') {
                $electives[] = $subject['short_code'] ?: $subject['title'];
            }
        }

        if (!empty($electives)) {
            return 'Electives: ' . implode(', ', $electives);
        }

        return 'Core subjects only';
    }

    $codes = [];
    foreach ($subjects as $subject) {
        $codes[] = $subject['short_code'] ?: $subject['title'];
    }

    return implode(', ', $codes);
}

/* =========================================================================
   FETCH STUDENT
========================================================================= */

$student = null;
$className = null;
$streamName = null;
$houseName = null;
$subjects = [];

try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM students
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$studentId, $userId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (PDOException $e) {
    $student = null;
}

if ($student) {
    if (!empty($student['class_id'])) {
        try {
            $stmt = $pdo->prepare("SELECT name FROM classes WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([(int) $student['class_id'], $userId]);
            $className = $stmt->fetchColumn() ?: null;
        } catch (PDOException $e) {
            $className = null;
        }
    }

    if (!empty($student['stream_id'])) {
        try {
            $stmt = $pdo->prepare("SELECT name FROM class_streams WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([(int) $student['stream_id'], $userId]);
            $streamName = $stmt->fetchColumn() ?: null;
        } catch (PDOException $e) {
            $streamName = null;
        }
    }

    if (!empty($student['house_id'])) {
        try {
            $stmt = $pdo->prepare("SELECT name FROM houses WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([(int) $student['house_id'], $userId]);
            $houseName = $stmt->fetchColumn() ?: null;
        } catch (PDOException $e) {
            $houseName = null;
        }
    }

    try {
        $stmt = $pdo->prepare("
            SELECT
                s.title,
                s.short_code,
                s.academic_level,
                s.compulsoriness,
                s.category
            FROM student_subjects ss
            JOIN subjects s ON s.id = ss.subject_id AND s.user_id = ss.user_id
            WHERE ss.student_id = ? AND ss.user_id = ?
            ORDER BY s.title ASC
        ");
        $stmt->execute([$studentId, $userId]);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $subjects = [];
    }
}

$fullName = $student
    ? trim(implode(' ', array_filter([
        $student['first_name'] ?? '',
        $student['middle_name'] ?? '',
        $student['last_name'] ?? '',
    ])))
    : '';

$photoSrc = $student['photo'] ?? '../global/default.png';
$age = $student ? age_from_dob($student['date_of_birth'] ?? null) : null;
$combination = $student ? combination_text($subjects, (string) $student['academic_level']) : '';

$guardianPhone = '';
if ($student) {
    $guardianPhone = trim(
        trim((string) ($student['guardian_country_code'] ?? '')) . ' ' .
        trim((string) ($student['guardian_phone'] ?? ''))
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - View Student Profile</title>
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

        .animate-fade-in-up {
            animation: fadeInUp 0.65s ease-out forwards;
        }

        .section-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 0.9rem;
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

        .profile-avatar {
            width: 5.25rem;
            height: 5.25rem;
            border-radius: 1rem;
            object-fit: cover;
            border: 1px solid #e5e7eb;
            background: #f9fafb;
        }

        .table-simple {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }

        .table-simple th {
            text-align: left;
            font-size: 0.7rem;
            text-transform: uppercase;
            color: #6b7280;
            font-weight: 800;
            padding: 0.65rem 0.75rem;
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
        }

        .table-simple td {
            padding: 0.7rem 0.75rem;
            border-bottom: 1px solid #f3f4f6;
            color: #374151;
            vertical-align: top;
        }

        @media print {
            nav,
            .no-print {
                display: none !important;
            }

            main {
                padding-top: 0 !important;
                max-width: 100% !important;
            }

            body {
                background: #ffffff !important;
            }

            .section-card {
                box-shadow: none !important;
                border: 1px solid #d1d5db !important;
                break-inside: avoid;
            }
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <?php if (!$student): ?>
            <div class="section-card animate-fade-in-up">
                <div class="text-center py-12">
                    <div class="w-16 h-16 mx-auto rounded-full bg-red-50 text-red-500 flex items-center justify-center text-3xl mb-4">
                        <i class="ri-error-warning-line"></i>
                    </div>
                    <h2 class="text-2xl font-black text-gray-800">Student not found</h2>
                    <p class="text-sm text-gray-500 mt-2">The student record you are trying to view does not exist or is not accessible.</p>

                    <div class="mt-6">
                        <a href="students.php" class="inline-flex items-center gap-2 bg-primary hover:bg-primary-dark text-white px-5 py-2.5 rounded-lg text-sm font-bold transition-colors">
                            <i class="ri-arrow-left-line"></i> Back to Student Directory
                        </a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Header -->
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-6 animate-fade-in-up">
                <div>
                    <h2 class="font-bold text-4xl md:text-6xl text-gray-400">
                        <span class="text-primary opacity-100">Student</span> Profile
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Comprehensive view of stored student information</p>
                </div>

                <div class="flex items-center gap-2 self-start xl:self-auto no-print">
                    <button onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-printer-line text-base text-gray-500"></i> Print Dossier
                    </button>

                    <a href="students.php" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-arrow-left-line text-lg"></i> Directory
                    </a>
                </div>
            </div>

            <!-- Summary Card -->
            <section class="section-card animate-fade-in-up">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                    <div class="flex items-center gap-5">
                        <img
                            src="<?= e($photoSrc) ?>"
                            alt="<?= e($fullName) ?>"
                            class="profile-avatar"
                            onerror="this.onerror=null; this.src='../global/default.png';"
                        >

                        <div>
                            <h1 class="text-2xl md:text-3xl font-black text-gray-900 leading-tight">
                                <?= e($fullName) ?>
                            </h1>

                            <?php if (!empty($student['preferred_name'])): ?>
                                <p class="text-sm text-gray-500 mt-1">
                                    Preferred: "<?= e($student['preferred_name']) ?>"
                                </p>
                            <?php endif; ?>

                            <div class="flex flex-wrap items-center gap-2 mt-3">
                                <?= status_badge((string) $student['enrollment_status']) ?>
                                <?= level_badge((string) $student['academic_level']) ?>
                                <?= boarding_badge((string) $student['boarding_status']) ?>
                            </div>
                        </div>
                    </div>

                    <div class="bg-teal-50 border border-teal-200 rounded-xl px-4 py-3 min-w-[260px]">
                        <div class="text-[10px] font-bold uppercase text-primary tracking-wider mb-1">Current Placement</div>
                        <div class="text-sm font-bold text-gray-800">
                            <?= e($className ?: 'No class assigned') ?>
                            <?= $streamName ? ' • ' . e($streamName) : '' ?>
                        </div>
                        <div class="text-sm text-gray-600 mt-1">
                            <?= e($houseName ?: 'No house assigned') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Official Identifiers -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-id-card-line"></i> Official Identifiers</h3>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <?= field('Admission Number', display_value($student['admission_number'] ?? null)) ?>
                    <?= field('UPI / LIN', display_value($student['upi_lin'] ?? null)) ?>
                    <?= field('NIN / Passport Number', display_value($student['nin_passport'] ?? null)) ?>
                </div>
            </section>

            <!-- Personal Details -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-user-6-line"></i> Personal Details</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?= field('First Name', display_value($student['first_name'] ?? null)) ?>
                    <?= field('Middle Name', display_value($student['middle_name'] ?? null)) ?>
                    <?= field('Last Name', display_value($student['last_name'] ?? null)) ?>
                    <?= field('Preferred Name', display_value($student['preferred_name'] ?? null)) ?>

                    <?= field('Gender', display_value(($student['gender'] ?? '') === 'FEMALE' ? 'Female' : 'Male')) ?>

                    <?= field(
                        'Date of Birth',
                        !empty($student['date_of_birth'])
                            ? e(format_date($student['date_of_birth'])) . ($age !== null ? ' <span class="text-xs text-gray-400 font-medium">(Age: ' . $age . ')</span>' : '')
                            : display_value(null)
                    ) ?>

                    <?= field('Nationality', display_value($student['nationality'] ?? null)) ?>
                    <?= field('Religion', display_value($student['religion'] ?? null)) ?>
                    <?= field('Primary Language', display_value($student['primary_language'] ?? null)) ?>
                </div>
            </section>

            <!-- Academic & Enrollment Details -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-graduation-cap-line"></i> Academic & Enrollment Details</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?= field('Academic Level', level_badge((string) $student['academic_level'])) ?>
                    <?= field('Class Allocation', display_value($className)) ?>
                    <?= field('Stream', display_value($streamName)) ?>
                    <?= field('Boarding Status', boarding_badge((string) $student['boarding_status'])) ?>

                    <?= field('House Allocation', display_value($houseName)) ?>
                    <?= field('Prefectship / Leadership Role', display_value($student['prefectship_role'] ?? null)) ?>
                    <?= field('Enrollment Status', status_badge((string) $student['enrollment_status'])) ?>

                    <?= field('Date Joined', display_value(!empty($student['date_joined']) ? format_date($student['date_joined']) : null)) ?>
                    <?= field('Date Left', display_value(!empty($student['date_left']) ? format_date($student['date_left']) : null)) ?>
                </div>
            </section>

            <!-- Subjects -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-book-3-line"></i> Subject Offering & Enrollment</h3>

                <?php if (empty($subjects)): ?>
                    <div class="bg-gray-50 border border-dashed border-gray-300 rounded-lg p-6 text-center text-sm text-gray-500">
                        No subjects have been assigned to this student yet.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 xl:grid-cols-3 gap-3 mb-4">
                        <?= field('Total Subjects', '<span class="text-lg font-black text-gray-900">' . count($subjects) . '</span>') ?>

                        <div class="xl:col-span-2 bg-teal-50 border border-teal-200 rounded-lg p-3">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-primary mb-1">
                                <?= e(level_label((string) $student['academic_level'])) ?> Profile
                            </div>
                            <div class="text-sm font-bold text-gray-800">
                                <?= e($combination ?: 'Subject list available below') ?>
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto border border-gray-200 rounded-lg">
                        <table class="table-simple">
                            <thead>
                                <tr>
                                    <th>Subject</th>
                                    <th>Code</th>
                                    <th>Category</th>
                                    <th>Type</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subjects as $subject): ?>
                                    <?php
                                        $typeLabel = subject_type_label($subject, (string) $student['academic_level']);
                                        $typeClass = subject_type_class($subject, (string) $student['academic_level']);
                                    ?>
                                    <tr>
                                        <td class="font-semibold text-gray-800"><?= e($subject['title']) ?></td>
                                        <td class="font-mono text-xs font-bold text-gray-600"><?= e($subject['short_code'] ?: '—') ?></td>
                                        <td><?= e(category_label($subject['category'] ?? null)) ?></td>
                                        <td>
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-bold uppercase <?= e($typeClass) ?>">
                                                <?= e($typeLabel) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Health & Special Needs -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-heart-pulse-line"></i> Health & Special Needs</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?= field('Medical Conditions', display_value($student['medical_conditions'] ?? null)) ?>
                    <?= field('Allergies', display_value($student['allergies'] ?? null)) ?>
                    <?= field('Disabilities', display_value($student['disabilities'] ?? null)) ?>
                    <?= field('Special Educational Needs', display_value($student['special_needs'] ?? null)) ?>
                </div>
            </section>

            <!-- Parent / Guardian Information -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-parent-line"></i> Parent / Guardian Information</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?= field('Guardian Name', display_value($student['guardian_name'] ?? null)) ?>
                    <?= field('Relationship to Student', display_value($student['guardian_relationship'] ?? null)) ?>
                    <?= field('Guardian Country', display_value($student['guardian_country'] ?? null)) ?>
                    <?= field('Primary Phone', display_value($guardianPhone !== '' ? $guardianPhone : null)) ?>

                    <?= field('Alternative Phone', display_value($student['guardian_alt_phone'] ?? null)) ?>
                    <?= field('Email Address', display_value($student['guardian_email'] ?? null)) ?>
                </div>
            </section>

            <!-- System Record -->
            <section class="section-card animate-fade-in-up">
                <h3 class="section-title"><i class="ri-database-2-line"></i> System Record</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?= field('Internal Record ID', display_value((string) $student['id'])) ?>
                    <?= field('Record Created', display_value(format_datetime($student['created_at'] ?? null))) ?>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>