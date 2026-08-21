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
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) $sent)) {
        json_out(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh the page.'], 419);
    }
}

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES);
}

function sanitize_theme_color(string $color): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#0d9488';
}

function ensure_reports_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS report_links (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                scope VARCHAR(50) NOT NULL DEFAULT 'CUMULATIVE',
                token CHAR(64) NOT NULL,
                expires_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_report_links_token (token),
                KEY idx_report_links_student (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sms_outbox (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NULL,
                phone VARCHAR(60) NULL,
                message TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_sms_outbox_user (user_id),
                KEY idx_sms_outbox_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore.
    }
}

function fetch_report_link(PDO $pdo, string $token): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM report_links
            WHERE token = ?
              AND (expires_at IS NULL OR expires_at > NOW())
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function get_school_profile(PDO $pdo, int $userId): array
{
    $profile = [
        'school_name' => 'School Loft Academy',
        'district' => '',
        'center_code' => '',
        'email' => '',
        'website' => '',
        'phone_primary' => '',
        'phone_secondary' => '',
        'po_box' => '',
        'address' => '',
        'academic_year' => (int) date('Y'),
        'active_term' => 'Term 1',
        'school_badge' => '../global/logo32.png',
    ];

    try {
        $stmt = $pdo->prepare("SELECT * FROM school_profile WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $profile = array_merge($profile, array_filter($row, fn($v) => $v !== null));
        }
    } catch (PDOException $e) {
        // Defaults.
    }

    return $profile;
}

function asset_path(?string $relative): ?string
{
    if (!$relative) {
        return null;
    }

    $path = __DIR__ . '/' . $relative;

    return file_exists($path) ? $path : null;
}

function format_date(?string $date): string
{
    if (!$date) {
        return '';
    }

    $dt = DateTime::createFromFormat('Y-m-d', $date);

    if (!$dt) {
        try {
            $dt = new DateTime($date);
        } catch (Exception $e) {
            return $date;
        }
    }

    return $dt->format('d M Y');
}

function format_score(float $raw, float $max): string
{
    $fmt = function (float $v): string {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    };

    return $fmt($raw) . '/' . $fmt($max);
}

function format_percent(float $value): string
{
    return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
}

function format_weight(float $value): string
{
    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
}

function current_page_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/reports.php', '?');

    return $scheme . '://' . $host . $path;
}

function get_scope_exam_sets(PDO $pdo, int $userId, string $scope, array $profile): array
{
    try {
        if ($scope === '' || $scope === 'CUMULATIVE') {
            $stmt = $pdo->prepare("
                SELECT *
                FROM exam_sets
                WHERE user_id = ?
                  AND include_report = 1
                  AND academic_year = ?
                  AND term = ?
                ORDER BY id ASC
            ");
            $stmt->execute([
                $userId,
                (int) ($profile['academic_year'] ?? date('Y')),
                $profile['active_term'] ?? 'Term 1',
            ]);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $stmt = $pdo->prepare("
            SELECT *
            FROM exam_sets
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([(int) $scope, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? [$row] : [];
    } catch (PDOException $e) {
        return [];
    }
}

function get_grading(PDO $pdo, int $userId, string $level): array
{
    $scheme = [
        'base_marks' => 100,
        'comments_mode' => 'AUTO',
        'bands' => [],
        'level' => $level,
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT base_marks, comments_mode
            FROM grading_schemes
            WHERE user_id = ? AND academic_level = ?
            LIMIT 1
        ");
        $stmt->execute([$userId, $level]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $scheme['base_marks'] = (int) $row['base_marks'];
            $scheme['comments_mode'] = $row['comments_mode'];
        }
    } catch (PDOException $e) {
        // Defaults.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT grade_label, min_score, max_score, point_worth, descriptor
            FROM grade_bands
            WHERE user_id = ? AND academic_level = ?
            ORDER BY min_score DESC
        ");
        $stmt->execute([$userId, $level]);
        $scheme['bands'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $scheme['bands'] = [];
    }

    return $scheme;
}

function grade_from_percent(array $grading, float $percent): array
{
    $percent = max(0.0, min(100.0, $percent));
    $base = (float) ($grading['base_marks'] ?: 100);
    $scaled = ($percent / 100) * $base;

    foreach ($grading['bands'] as $band) {
        $min = (float) $band['min_score'];
        $max = (float) $band['max_score'];

        if ($scaled >= $min && $scaled <= $max) {
            return [
                'grade' => $band['grade_label'],
                'descriptor' => $band['descriptor'] ?? '',
                'point_worth' => $band['point_worth'] !== null ? (float) $band['point_worth'] : null,
            ];
        }
    }

    return [
        'grade' => null,
        'descriptor' => null,
        'point_worth' => null,
    ];
}

function overall_remark(?float $average): string
{
    if ($average === null) {
        return '';
    }

    if ($average >= 80) return 'Excellent performance. Keep it up.';
    if ($average >= 70) return 'Very good performance. Aim higher.';
    if ($average >= 60) return 'Good performance. More effort is needed.';
    if ($average >= 50) return 'Fair performance. Needs improvement.';

    return 'Weak performance. Serious improvement is required.';
}

function headteacher_remark(?float $average): string
{
    if ($average === null) {
        return '';
    }

    if ($average >= 80) return 'Outstanding result. Promoted with excellence.';
    if ($average >= 70) return 'Very good result. Keep striving.';
    if ($average >= 60) return 'Good result. Continue working hard.';
    if ($average >= 50) return 'Fair result. More discipline and effort required.';

    return 'Needs serious academic support and improvement.';
}

function get_exam_mark(PDO $pdo, int $userId, int $examId, int $studentId, int $subjectId): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT component, raw_score, max_score, remarks
            FROM marks
            WHERE user_id = ?
              AND exam_set_id = ?
              AND student_id = ?
              AND subject_id = ?
              AND raw_score IS NOT NULL
        ");
        $stmt->execute([$userId, $examId, $studentId, $subjectId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return null;
        }

        $combined = array_filter($rows, fn($r) => $r['component'] === 'COMBINED');
        $use = !empty($combined) ? $combined : $rows;

        $raw = 0.0;
        $max = 0.0;
        $remarks = null;

        foreach ($use as $row) {
            $raw += (float) $row['raw_score'];
            $max += (float) $row['max_score'];

            if ($remarks === null && trim((string) $row['remarks']) !== '') {
                $remarks = $row['remarks'];
            }
        }

        if ($max <= 0) {
            return null;
        }

        $percent = min(100.0, ($raw / $max) * 100);

        return [
            'raw' => $raw,
            'max' => $max,
            'percent' => $percent,
            'display' => format_score($raw, $max),
            'remarks' => $remarks,
        ];
    } catch (PDOException $e) {
        return null;
    }
}

function compute_class_reports(PDO $pdo, int $userId, int $classId, int $streamId, string $scope, array $profile): array
{
    $className = '';
    $streamName = '';
    $level = 'OLEVEL';

    try {
        $stmt = $pdo->prepare("
            SELECT name, academic_level, no_stream
            FROM classes
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$classId, $userId]);
        $class = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($class) {
            $className = $class['name'];
            $level = $class['academic_level'] ?: $level;
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    if ($streamId > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT name
                FROM class_streams
                WHERE id = ? AND user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$streamId, $userId]);
            $streamName = (string) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $streamName = '';
        }
    }

    $students = [];

    try {
        $sql = "
            SELECT id, first_name, middle_name, last_name, preferred_name, admission_number,
                   gender, academic_level, class_id, stream_id, photo, guardian_phone, guardian_name
            FROM students
            WHERE user_id = ?
              AND enrollment_status = 'ACTIVE'
              AND class_id = ?
        ";

        $params = [$userId, $classId];

        if ($streamId > 0) {
            $sql .= " AND stream_id = ?";
            $params[] = $streamId;
        }

        $sql .= " ORDER BY first_name ASC, last_name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $students = [];
    }

    $year = (int) ($profile['academic_year'] ?? date('Y'));

    if ($scope === '' || $scope === 'CUMULATIVE') {
        $reportTitle = 'End of ' . ($profile['active_term'] ?? 'Term') . ' Student Assessment Performance Report (' . $year . ')';
    } else {
        $examSetsForTitle = get_scope_exam_sets($pdo, $userId, $scope, $profile);
        $examTitle = $examSetsForTitle[0]['title'] ?? 'Exam';
        $reportTitle = $examTitle . ' Student Assessment Performance Report (' . $year . ')';
    }

    if (empty($students)) {
        return [
            'class_id' => $classId,
            'stream_id' => $streamId,
            'class_name' => $className,
            'stream_name' => $streamName,
            'level' => $level,
            'exam_columns' => [],
            'grading' => get_grading($pdo, $userId, $level),
            'students' => [],
            'total' => 0,
            'scope' => $scope,
            'report_title' => $reportTitle,
            'show_exam_percents' => $scope === '' || $scope === 'CUMULATIVE',
        ];
    }

    if (empty($students[0]['academic_level']) === false) {
        $level = $students[0]['academic_level'];
    }

    $grading = get_grading($pdo, $userId, $level);
    $examSets = get_scope_exam_sets($pdo, $userId, $scope, $profile);

    $examColumns = [];
    foreach ($examSets as $exam) {
        $examColumns[] = [
            'exam_set_id' => (int) $exam['id'],
            'label' => $exam['short_code'] ?: $exam['title'],
            'title' => $exam['title'],
            'weight' => (float) $exam['report_weight'],
        ];
    }

    $results = [];

    foreach ($students as $student) {
        $studentId = (int) $student['id'];

        $subjects = [];

        try {
            $stmt = $pdo->prepare("
                SELECT s.id, s.title, s.short_code, s.compulsoriness, s.category
                FROM subjects s
                JOIN student_subjects ss ON ss.subject_id = s.id AND ss.user_id = s.user_id
                WHERE ss.student_id = ? AND ss.user_id = ?
                ORDER BY s.title ASC
            ");
            $stmt->execute([$studentId, $userId]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $subjects = [];
        }

        $rows = [];
        $finalPercents = [];
        $pointSum = 0.0;
        $hasPoints = false;

        foreach ($subjects as $subject) {
            $subjectId = (int) $subject['id'];
            $examResults = [];
            $weightedSum = 0.0;
            $weightTotal = 0.0;
            $percentList = [];
            $subjectRemark = null;

            foreach ($examSets as $exam) {
                $mark = get_exam_mark($pdo, $userId, (int) $exam['id'], $studentId, $subjectId);

                if ($mark === null) {
                    $examResults[(int) $exam['id']] = null;
                    continue;
                }

                $examResults[(int) $exam['id']] = $mark;
                $percentList[] = $mark['percent'];

                $weight = (float) ($exam['report_weight'] ?? 0);
                if ($weight > 0) {
                    $weightedSum += $mark['percent'] * $weight;
                    $weightTotal += $weight;
                }

                if ($subjectRemark === null && $mark['remarks'] !== null && trim((string) $mark['remarks']) !== '') {
                    $subjectRemark = $mark['remarks'];
                }
            }

            $finalPercent = null;

            if ($weightTotal > 0) {
                $finalPercent = $weightedSum / $weightTotal;
            } elseif (!empty($percentList)) {
                $finalPercent = array_sum($percentList) / count($percentList);
            }

            $gradeInfo = $finalPercent !== null ? grade_from_percent($grading, $finalPercent) : null;

            if ($subjectRemark === null && $gradeInfo && !empty($gradeInfo['descriptor'])) {
                $subjectRemark = $gradeInfo['descriptor'];
            }

            $rowWeight = null;

            if ($level === 'ALEVEL') {
                if (strtoupper((string) $subject['compulsoriness']) === 'SUBSIDIARY') {
                    if ($finalPercent !== null) {
                        $rowWeight = $finalPercent >= 50 ? 1.0 : 0.0;
                    }
                } else {
                    $rowWeight = $gradeInfo['point_worth'] ?? null;
                }
            } elseif ($level === 'PRIMARY') {
                $rowWeight = $gradeInfo['point_worth'] ?? null;
            }

            if ($finalPercent !== null) {
                $finalPercents[] = $finalPercent;
            }

            if ($rowWeight !== null) {
                $pointSum += (float) $rowWeight;
                $hasPoints = true;
            }

            $rows[] = [
                'subject_id' => $subjectId,
                'subject_title' => $subject['title'],
                'short_code' => $subject['short_code'],
                'compulsoriness' => $subject['compulsoriness'],
                'exams' => $examResults,
                'final_percent' => $finalPercent,
                'grade' => $gradeInfo['grade'] ?? null,
                'point_worth' => $gradeInfo['point_worth'] ?? null,
                'weight' => $rowWeight,
                'remark' => $subjectRemark,
            ];
        }

        $averagePercent = !empty($finalPercents)
            ? array_sum($finalPercents) / count($finalPercents)
            : null;

        $aggregateValue = null;
        $aggregateLabel = '';

        if ($hasPoints) {
            $aggregateValue = $pointSum;
            $aggregateLabel = format_weight($pointSum) . ' Pts';
        } elseif ($averagePercent !== null) {
            $aggregateValue = round($averagePercent, 1);
            $aggregateLabel = format_percent($averagePercent) . '%';
        }

        $fullName = trim(implode(' ', array_filter([
            $student['first_name'] ?? '',
            $student['middle_name'] ?? '',
            $student['last_name'] ?? '',
        ])));

        $results[] = [
            'student' => [
                'id' => $studentId,
                'full_name' => $fullName,
                'preferred_name' => $student['preferred_name'] ?? '',
                'admission_number' => $student['admission_number'] ?? '',
                'gender' => $student['gender'] ?? '',
                'photo' => $student['photo'] ?? null,
                'guardian_name' => $student['guardian_name'] ?? '',
                'guardian_phone' => $student['guardian_phone'] ?? '',
            ],
            'rows' => $rows,
            'average_percent' => $averagePercent,
            'aggregate_value' => $aggregateValue,
            'aggregate_label' => $aggregateLabel,
            'rank' => null,
        ];
    }

    usort($results, function ($a, $b) use ($level) {
        if ($level === 'PRIMARY' && $a['aggregate_value'] !== null && $b['aggregate_value'] !== null) {
            return $a['aggregate_value'] <=> $b['aggregate_value'];
        }

        if ($level === 'ALEVEL' && $a['aggregate_value'] !== null && $b['aggregate_value'] !== null) {
            return $b['aggregate_value'] <=> $a['aggregate_value'];
        }

        $aAvg = $a['average_percent'] ?? -1;
        $bAvg = $b['average_percent'] ?? -1;

        return $bAvg <=> $aAvg;
    });

    foreach ($results as $index => &$result) {
        $result['rank'] = $index + 1;
    }
    unset($result);

    return [
        'class_id' => $classId,
        'stream_id' => $streamId,
        'class_name' => $className,
        'stream_name' => $streamName,
        'level' => $level,
        'exam_columns' => $examColumns,
        'grading' => $grading,
        'students' => $results,
        'total' => count($results),
        'scope' => $scope,
        'report_title' => $reportTitle,
        'show_exam_percents' => $scope === '' || $scope === 'CUMULATIVE',
    ];
}

function assemble_report_data(array $computed, array $studentResult, array $profile, array $options): array
{
    $student = $studentResult['student'];

    $showWeightColumn = false;

    if (in_array($computed['level'], ['ALEVEL', 'PRIMARY'], true)) {
        foreach ($studentResult['rows'] as $row) {
            if ($row['weight'] !== null) {
                $showWeightColumn = true;
                break;
            }
        }
    }

    return [
        'school' => $profile,
        'student' => $student,
        'class_name' => $computed['class_name'],
        'stream_name' => $computed['stream_name'],
        'level' => $computed['level'],
        'report_title' => $computed['report_title'],
        'rank' => $studentResult['rank'],
        'total' => $computed['total'],
        'average_percent' => $studentResult['average_percent'],
        'exam_columns' => $computed['exam_columns'],
        'rows' => $studentResult['rows'],
        'grading' => $computed['grading'],
        'show_exam_percents' => $computed['show_exam_percents'],
        'show_weight_column' => $showWeightColumn,
        'class_teacher_remark' => overall_remark($studentResult['average_percent']),
        'headteacher_remark' => headteacher_remark($studentResult['average_percent']),
        'next_term' => $options['next_term'] ?? '',
        'theme_color' => $options['theme_color'] ?? '#0d9488',
        'options' => $options,
    ];
}

function render_report_html(array $data, bool $forPdf = false): string
{
    $theme = sanitize_theme_color((string) ($data['theme_color'] ?? '#0d9488'));
    $school = $data['school'];
    $student = $data['student'];
    $options = $data['options'];

    $badgeRel = $school['school_badge'] ?? null;
    $badgeExists = asset_path($badgeRel);
    $badgeSrc = null;

    if ($badgeExists) {
        $badgeSrc = $forPdf ? $badgeExists : $badgeRel;
    }

    $photoRel = $student['photo'] ?? null;
    $photoExists = !empty($options['photo']) ? asset_path($photoRel) : null;
    $photoSrc = null;

    if ($photoExists) {
        $photoSrc = $forPdf ? $photoExists : $photoRel;
    }

    $contactParts = array_filter([
        $school['po_box'] ?? '',
        $school['address'] ?? '',
        $school['phone_primary'] ? ('Tel: ' . $school['phone_primary']) : '',
        $school['email'] ? ('Email: ' . $school['email']) : '',
    ]);

    $contact = implode(' • ', $contactParts);

    /* Header */
    $headerCells = '<tr>';

    if ($badgeSrc) {
        $headerCells .= '<td width="10%"><img src="' . e($badgeSrc) . '" style="width: 90px; height: auto;"></td>';
    }

    $centerWidth = '100%';
    if ($badgeSrc && $photoSrc) {
        $centerWidth = '70%';
    } elseif ($badgeSrc || $photoSrc) {
        $centerWidth = '80%';
    }

    $headerCells .= '<td width="' . $centerWidth . '" style="padding-left: 10px; text-align: center;">
        <div class="school-title">' . e($school['school_name']) . '</div>
        <div class="school-sub">' . e($contact) . '</div>
    </td>';

    if ($photoSrc) {
        $headerCells .= '<td width="20%"><img src="' . e($photoSrc) . '" style="width: 90px; float: right;"></td>';
    }

    $headerCells .= '</tr>';

    /* Bio */
    $classStream = trim(($data['class_name'] ?? '') . ' ' . ($data['stream_name'] ?? ''));

    $rankCell = '';

    if (!empty($options['rank']) && !empty($data['rank'])) {
        $rankValue = str_pad((string) $data['rank'], 2, '0', STR_PAD_LEFT) . ' / ' . (int) $data['total'];
        $rankCell = '<td><span class="bio-label">Class Rank</span><br><strong>' . e($rankValue) . '</strong></td>';
    }

    $bioHtml = '
        <table class="bio-table">
            <tr>
                <td width="50%"><span class="bio-label">Student Name</span><br><strong>' . e($student['full_name']) . '</strong></td>
                <td width="50%"><span class="bio-label">Admission No</span><br><strong style="font-family: monospace;">' . e($student['admission_number']) . '</strong></td>
            </tr>
            <tr>
                <td><span class="bio-label">Class & Stream</span><br><strong>' . e($classStream) . '</strong></td>
                ' . $rankCell . '
            </tr>
        </table>
    ';

    /* Marks table */
    $marksHtml = '';
    $gradingHtml = '';

    if (!empty($data['exam_columns']) && !empty($data['rows'])) {
        $examHeader = '';

        foreach ($data['exam_columns'] as $col) {
            $label = $col['label'];

            if (!empty($data['show_exam_percents']) && (float) $col['weight'] > 0) {
                $label .= ' (' . format_weight((float) $col['weight']) . '%)';
            }

            $examHeader .= '<th width="10%" align="center">' . e($label) . '</th>';
        }

        $weightHeader = '';
        if (!empty($data['show_weight_column'])) {
            $weightHeader = '<th width="8%" align="center">Weight</th>';
        }

        $tbody = '';
        $alt = false;

        foreach ($data['rows'] as $row) {
            $examCells = '';
            $hasContent = false;

            foreach ($data['exam_columns'] as $col) {
                $mark = $row['exams'][$col['exam_set_id']] ?? null;

                if ($mark) {
                    $examCells .= '<td align="center">' . e($mark['display']) . '</td>';
                    $hasContent = true;
                } else {
                    $examCells .= '<td align="center"></td>';
                }
            }

            $final = '';
            if ($row['final_percent'] !== null) {
                $final = '<b>' . e(format_percent((float) $row['final_percent'])) . '%</b>';
                $hasContent = true;
            }

            $grade = '';
            if (!empty($row['grade'])) {
                $grade = '<td align="center" style="color:' . $theme . '; font-weight:bold;">' . e($row['grade']) . '</td>';
                $hasContent = true;
            } else {
                $grade = '<td align="center"></td>';
            }

            $weightCell = '';
            if (!empty($data['show_weight_column'])) {
                if ($row['weight'] !== null) {
                    $weightCell = '<td align="center">' . e(format_weight((float) $row['weight'])) . '</td>';
                    $hasContent = true;
                } else {
                    $weightCell = '<td align="center"></td>';
                }
            }

            $remark = '';
            if (!empty($row['remark'])) {
                $remark = e($row['remark']);
                $hasContent = true;
            }

            if (!$hasContent) {
                continue;
            }

            $tbody .= '
                <tr' . ($alt ? ' class="bg-alt"' : '') . '>
                    <td><b>' . e($row['subject_title']) . '</b></td>
                    ' . $examCells . '
                    <td align="center">' . $final . '</td>
                    ' . $grade . '
                    ' . $weightCell . '
                    <td>' . $remark . '</td>
                </tr>
            ';

            $alt = !$alt;
        }

        if ($tbody !== '') {
            $marksHtml = '
                <table class="marks-table">
                    <thead>
                        <tr>
                            <th align="left">Subject Name</th>
                            ' . $examHeader . '
                            <th width="10%" align="center">Final (%)</th>
                            <th width="8%" align="center">Grade</th>
                            ' . $weightHeader . '
                            <th align="left">Teacher Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        ' . $tbody . '
                    </tbody>
                </table>
            ';

            if (!empty($data['grading']['bands'])) {
                $gradingCells = '';

                foreach ($data['grading']['bands'] as $band) {
                    $cell = '<td><b>' . e($band['grade_label']) . '</b><br>(' . e((string) $band['min_score']) . '-' . e((string) $band['max_score']) . ')';

                    if (!empty($data['show_weight_column']) && isset($band['point_worth']) && $band['point_worth'] !== null && (float) $band['point_worth'] != 0.0) {
                        $cell .= '<br>' . e(format_weight((float) $band['point_worth'])) . ' Pts';
                    }

                    $cell .= '</td>';

                    $gradingCells .= $cell;
                }

                $gradingHtml = '
                    <table class="grading-table">
                        <thead>
                            <tr>
                                <th colspan="' . count($data['grading']['bands']) . '">Official Academic Grading Scale</th>
                            </tr>
                        </thead>
                        <tr>
                            ' . $gradingCells . '
                        </tr>
                    </table>
                ';
            }
        }
    }

    /* Remarks */
    $remarksHtml = '';

    if (!empty($options['class_teacher_remark']) && trim((string) $data['class_teacher_remark']) !== '') {
        $remarksHtml .= '
            <div class="remark-box">
                <span class="remark-title">Class Teacher\'s Remarks:</span>
                <div class="remark-text">"' . e($data['class_teacher_remark']) . '"</div>
            </div>
        ';
    }

    if (!empty($options['headteacher_signature']) && trim((string) $data['headteacher_remark']) !== '') {
        $remarksHtml .= '
            <div class="remark-box">
                <span class="remark-title">Headteacher\'s Remarks:</span>
                <div class="remark-text">"' . e($data['headteacher_remark']) . '"</div>
            </div>
        ';
    }

    /* Footer */
    $footerHtml = '';

    $nextTermCell = '';
    if (!empty($options['show_next_term']) && !empty($data['next_term'])) {
        $nextTermCell = '
            <span class="footer-label">Next Term Begins</span><br>
            <span class="footer-val">' . e(format_date($data['next_term'])) . '</span>
        ';
    }

    $signatureCell = '';
    if (!empty($options['headteacher_signature'])) {
        $signatureCell = '
            <hr style="width: 100%;"/>
            <span class="footer-label">Official Stamp & Signature</span><br>
            <span style="font-family: serif; font-style: italic; font-weight: bold; color: ' . $theme . '; font-size: 13px;">Headmaster</span>
        ';
    }

    if ($nextTermCell !== '' && $signatureCell !== '') {
        $footerHtml = '
            <table class="footer-table">
                <tr>
                    <td width="50%">' . $nextTermCell . '</td>
                    <td width="50%" align="right" style="border-top: 2px gray solid">' . $signatureCell . '</td>
                </tr>
            </table>
        ';
    } elseif ($nextTermCell !== '') {
        $footerHtml = '
            <table class="footer-table">
                <tr>
                    <td width="100%">' . $nextTermCell . '</td>
                </tr>
            </table>
        ';
    } elseif ($signatureCell !== '') {
        $footerHtml = '
            <table class="footer-table">
                <tr>
                    <td width="100%" align="right" style="border-top: 2px gray solid">' . $signatureCell . '</td>
                </tr>
            </table>
        ';
    }

    return '
    <!DOCTYPE html>
    <html>
    <head>
    <style>
        body { font-family: sans-serif; font-size: 11px; color: #1f2937; }
        .header-table, .bio-table, .marks-table, .grading-table, .footer-table { width: 100%; border-collapse: collapse; }
        .header-table td { vertical-align: middle; }
        .school-title { font-size: 21px; font-weight: bold; color: ' . $theme . '; margin: 0; }
        .school-sub { font-size: 11px; color: #6b7280; }
        .report-title { font-size: 14px; font-weight: bold; color: ' . $theme . '; text-decoration: underline; text-transform: uppercase; margin-top: 4px; text-align: center; }

        .bio-table { margin: 10px 0; }
        .bio-table td { padding: 5px 8px; font-size: 12px; }
        .bio-table td strong { position: relative; top: -12px; text-transform: uppercase; }
        .bio-label { color: #6b7280; font-size: 12px;}

        .marks-table th { background: ' . $theme . '; color: #ffffff; padding: 6px; font-size: 11px; text-transform: uppercase; border: 1px solid ' . $theme . '; }
        .marks-table td { padding: 6px; border: 1px solid #e5e7eb; font-size: 11px; }
        .bg-alt { background: #f9fafb; }

        .grading-table { margin-top: 10px; border: 1px solid #cbd5e1; }
        .grading-table th { background: #334155; color: #fff; font-size: 10px; text-transform: uppercase; padding: 3px; }
        .grading-table td { text-align: center; padding: 4px; font-size: 10px; border: 1px solid #cbd5e1; background: #f8fafc; }

        .remark-box { padding: 8px; margin-top: 8px; }
        .remark-title { font-weight: bold; color: #374151; font-size: 12px; }
        .remark-text { color: #4b5563; font-style: italic; font-size: 12px; margin-top: 2px; }

        .footer-table { margin-top: 15px; padding-top: 10px; }
        .footer-label { font-size: 11px; color: #9ca3af; text-transform: uppercase; font-weight: bold; }
        .footer-val { font-size: 12px; font-weight: bold; color: #1f2937; }
    </style>
    </head>
    <body>

        <!-- Header -->
        <table class="header-table">
            ' . $headerCells . '
        </table>

        <br/>
        <div class="report-title">' . e($data['report_title']) . '</div>

        <!-- Student Bio -->
        ' . $bioHtml . '

        <!-- Marks Matrix -->
        ' . $marksHtml . '

        <!-- Grading Scale Matrix -->
        ' . $gradingHtml . '

        <!-- Remarks -->
        ' . $remarksHtml . '

        <br/><br/>

        <!-- Footer -->
        ' . $footerHtml . '

    </body>
    </html>';
}

/* =========================================================================
   BOOTSTRAP / TOKEN AUTH
========================================================================= */

ensure_reports_tables($pdo);

$action = $_GET['action'] ?? $_POST['action'] ?? null;
$publicToken = str_field($_GET, 'token');
$reportLink = null;
$linkError = null;

if ($publicToken !== '') {
    $reportLink = fetch_report_link($pdo, $publicToken);

    if (!$reportLink) {
        $linkError = 'This report link is invalid or has expired.';
    }
}

if ($linkError !== null && $action !== null) {
    if ($action === 'pdf' || $action === 'preview') {
        http_response_code(403);
        die($linkError);
    }

    json_out(['ok' => false, 'error' => $linkError], 403);
}

if (!$reportLink && empty($_SESSION['user_id'])) {
    if ($action === 'pdf' || $action === 'preview') {
        http_response_code(403);
        die('Invalid or expired report link.');
    }

    header('Location: ../school_login.php');
    exit;
}

$userId = $reportLink ? (int) $reportLink['user_id'] : (int) ($_SESSION['user_id'] ?? 0);
$isPublic = $reportLink !== null;

if (!empty($_SESSION['user_id'])) {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrfToken = $_SESSION['csrf_token'];
} else {
    $csrfToken = '';
}

if ($action === 'pdf') {
    $autoloader = __DIR__ . '/../vendor/autoload.php';

    if (!file_exists($autoloader)) {
        http_response_code(500);
        die('mPDF is not installed. Please run Composer install and ensure vendor/autoload.php exists.');
    }

    require_once $autoloader;

    if (!class_exists('\Mpdf\Mpdf')) {
        http_response_code(500);
        die('mPDF could not be loaded.');
    }
}

/* =========================================================================
   ACTIONS
========================================================================= */

if ($action !== null) {

    if ($isPublic && !in_array($action, ['pdf'], true)) {
        json_out(['ok' => false, 'error' => 'This link can only be used to view the PDF report.'], 403);
    }

    /* ---------------------------------------------------------------------
       META
    --------------------------------------------------------------------- */
    if ($action === 'meta') {
        $profile = get_school_profile($pdo, $userId);

        $classes = [];
        $streams = [];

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

        $classOptions = [];

        foreach ($classes as $class) {
            $classStreams = array_filter($streams, fn($s) => (int) $s['class_id'] === (int) $class['id']);

            if ((int) $class['no_stream'] === 1 || empty($classStreams)) {
                $classOptions[] = [
                    'value' => $class['id'] . '_0',
                    'class_id' => (int) $class['id'],
                    'stream_id' => 0,
                    'label' => $class['name'],
                ];
            } else {
                foreach ($classStreams as $stream) {
                    $classOptions[] = [
                        'value' => $class['id'] . '_' . $stream['id'],
                        'class_id' => (int) $class['id'],
                        'stream_id' => (int) $stream['id'],
                        'label' => $class['name'] . ' ' . $stream['name'],
                    ];
                }
            }
        }

        $examSets = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, term, academic_year, report_weight
                FROM exam_sets
                WHERE user_id = ?
                ORDER BY academic_year DESC, term ASC, id ASC
            ");
            $stmt->execute([$userId]);
            $examSets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $examSets = [];
        }

        json_out([
            'ok' => true,
            'profile' => $profile,
            'class_options' => $classOptions,
            'exam_sets' => $examSets,
            'default_next_term' => date('Y-m-d', strtotime('+30 days')),
            'default_theme' => '#0d9488',
        ]);
    }

    /* ---------------------------------------------------------------------
       STUDENT REPORT LIST
    --------------------------------------------------------------------- */
    if ($action === 'students') {
        $classId = (int) ($_GET['class_id'] ?? 0);
        $streamId = (int) ($_GET['stream_id'] ?? 0);
        $scope = strtoupper(str_field($_GET, 'scope', 'CUMULATIVE'));

        if ($classId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a class.'], 422);
        }

        $profile = get_school_profile($pdo, $userId);
        $computed = compute_class_reports($pdo, $userId, $classId, $streamId, $scope, $profile);

        $list = [];

        foreach ($computed['students'] as $result) {
            $list[] = [
                'id' => $result['student']['id'],
                'full_name' => $result['student']['full_name'],
                'admission_number' => $result['student']['admission_number'],
                'aggregate_label' => $result['aggregate_label'],
                'guardian_phone' => $result['student']['guardian_phone'],
            ];
        }

        json_out([
            'ok' => true,
            'students' => $list,
            'class_name' => $computed['class_name'],
            'stream_name' => $computed['stream_name'],
            'total' => $computed['total'],
        ]);
    }

    /* ---------------------------------------------------------------------
       SMS LINKS
    --------------------------------------------------------------------- */
    if ($action === 'sms_links' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $classId = (int) ($_POST['class_id'] ?? 0);
        $streamId = (int) ($_POST['stream_id'] ?? 0);
        $scope = strtoupper(str_field($_POST, 'scope', 'CUMULATIVE'));
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $template = str_field($_POST, 'template');

        if ($template === '') {
            $template = 'Dear Parent, the report card for {STUDENT_NAME} is available. View/Download here: {LINK}';
        }

        $profile = get_school_profile($pdo, $userId);
        $pageUrl = current_page_url();
        $queued = 0;
        $sample = '';

        $targets = [];

        if ($studentId > 0) {
            try {
                $stmt = $pdo->prepare("
                    SELECT id, first_name, middle_name, last_name, admission_number, guardian_phone
                    FROM students
                    WHERE id = ? AND user_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$studentId, $userId]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($student) {
                    $fullName = trim(implode(' ', array_filter([
                        $student['first_name'] ?? '',
                        $student['middle_name'] ?? '',
                        $student['last_name'] ?? '',
                    ])));

                    $targets[] = [
                        'id' => (int) $student['id'],
                        'full_name' => $fullName,
                        'admission_number' => $student['admission_number'] ?? '',
                        'guardian_phone' => $student['guardian_phone'] ?? '',
                        'class_label' => '',
                    ];
                }
            } catch (PDOException $e) {
                // Ignore.
            }
        } else {
            if ($classId <= 0) {
                json_out(['ok' => false, 'error' => 'Please select a class.'], 422);
            }

            $computed = compute_class_reports($pdo, $userId, $classId, $streamId, $scope, $profile);

            foreach ($computed['students'] as $result) {
                $targets[] = [
                    'id' => $result['student']['id'],
                    'full_name' => $result['student']['full_name'],
                    'admission_number' => $result['student']['admission_number'],
                    'guardian_phone' => $result['student']['guardian_phone'],
                    'class_label' => trim($computed['class_name'] . ' ' . $computed['stream_name']),
                ];
            }
        }

        try {
            $pdo->beginTransaction();

            foreach ($targets as $target) {
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+30 days'));

                $del = $pdo->prepare("
                    DELETE FROM report_links
                    WHERE user_id = ? AND student_id = ? AND scope = ?
                ");
                $del->execute([$userId, $target['id'], $scope]);

                $ins = $pdo->prepare("
                    INSERT INTO report_links (user_id, student_id, scope, token, expires_at)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $ins->execute([$userId, $target['id'], $scope, $token, $expires]);

                $link = $pageUrl . '?action=pdf&token=' . $token;

                $message = str_replace(
                    ['{STUDENT_NAME}', '{LINK}', '{CLASS}', '{ADMISSION}'],
                    [$target['full_name'], $link, $target['class_label'], $target['admission_number']],
                    $template
                );

                if ($sample === '') {
                    $sample = $message;
                }

                if (!empty($target['guardian_phone'])) {
                    $sms = $pdo->prepare("
                        INSERT INTO sms_outbox (user_id, student_id, phone, message, status)
                        VALUES (?, ?, ?, ?, 'PENDING')
                    ");
                    $sms->execute([$userId, $target['id'], $target['guardian_phone'], $message]);
                    $queued++;
                }
            }

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not generate SMS links.'], 422);
        }

        json_out([
            'ok' => true,
            'message' => "Generated report links and queued {$queued} SMS message(s).",
            'queued' => $queued,
            'sample_message' => $sample,
        ]);
    }

    /* ---------------------------------------------------------------------
       PREVIEW HTML
    --------------------------------------------------------------------- */
    if ($action === 'preview') {
        $classId = (int) ($_GET['class_id'] ?? 0);
        $streamId = (int) ($_GET['stream_id'] ?? 0);
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $scope = strtoupper(str_field($_GET, 'scope', 'CUMULATIVE'));

        $options = [
            'rank' => (int) ($_GET['rank'] ?? 1),
            'photo' => (int) ($_GET['photo'] ?? 1),
            'headteacher_signature' => (int) ($_GET['signature'] ?? 1),
            'class_teacher_remark' => (int) ($_GET['remark'] ?? 1),
            'show_next_term' => (int) ($_GET['next_term_toggle'] ?? 1),
            'next_term' => str_field($_GET, 'next_term'),
            'theme_color' => sanitize_theme_color(str_field($_GET, 'theme_color', '#0d9488')),
        ];

        if ($classId <= 0 || $studentId <= 0) {
            http_response_code(422);
            die('Missing report parameters.');
        }

        $profile = get_school_profile($pdo, $userId);
        $computed = compute_class_reports($pdo, $userId, $classId, $streamId, $scope, $profile);

        $selected = null;

        foreach ($computed['students'] as $result) {
            if ((int) $result['student']['id'] === $studentId) {
                $selected = $result;
                break;
            }
        }

        if (!$selected) {
            http_response_code(404);
            die('Student not found in this class.');
        }

        $data = assemble_report_data($computed, $selected, $profile, $options);

        header('Content-Type: text/html; charset=utf-8');
        echo render_report_html($data, false);
        exit;
    }

    /* ---------------------------------------------------------------------
       PDF EXPORT
    --------------------------------------------------------------------- */
    if ($action === 'pdf') {
        $options = [
            'rank' => (int) ($_GET['rank'] ?? 1),
            'photo' => (int) ($_GET['photo'] ?? 1),
            'headteacher_signature' => (int) ($_GET['signature'] ?? 1),
            'class_teacher_remark' => (int) ($_GET['remark'] ?? 1),
            'show_next_term' => (int) ($_GET['next_term_toggle'] ?? 1),
            'next_term' => str_field($_GET, 'next_term', date('Y-m-d', strtotime('+30 days'))),
            'theme_color' => sanitize_theme_color(str_field($_GET, 'theme_color', '#0d9488')),
        ];

        $profile = get_school_profile($pdo, $userId);

        if ($reportLink) {
            $studentId = (int) $reportLink['student_id'];
            $scope = (string) $reportLink['scope'];

            try {
                $stmt = $pdo->prepare("SELECT class_id, stream_id FROM students WHERE id = ? AND user_id = ? LIMIT 1");
                $stmt->execute([$studentId, $userId]);
                $studentClass = $stmt->fetch(PDO::FETCH_ASSOC);

                $classId = $studentClass ? (int) $studentClass['class_id'] : 0;
                $streamId = $studentClass ? (int) $studentClass['stream_id'] : 0;
            } catch (PDOException $e) {
                die('Student record not found for this report link.');
            }

            $computed = compute_class_reports($pdo, $userId, $classId, $streamId, $scope, $profile);

            $selected = null;
            foreach ($computed['students'] as $result) {
                if ((int) $result['student']['id'] === $studentId) {
                    $selected = $result;
                    break;
                }
            }

            if (!$selected) {
                die('Report data not found for this link.');
            }

            $data = assemble_report_data($computed, $selected, $profile, $options);
            $html = render_report_html($data, true);

            $mpdf = new \Mpdf\Mpdf([
                'format' => 'A4',
                'orientation' => 'P',
                'margin_left' => 12,
                'margin_right' => 12,
                'margin_top' => 12,
                'margin_bottom' => 12,
            ]);

            $mpdf->WriteHTML($html);

            $fileName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $selected['student']['full_name']) . '_Report_Card.pdf';
            $mpdf->Output($fileName, 'I');
            exit;
        }

        $batch = isset($_GET['batch']);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $streamId = (int) ($_GET['stream_id'] ?? 0);
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $scope = strtoupper(str_field($_GET, 'scope', 'CUMULATIVE'));

        if ($classId <= 0) {
            die('Please select a class.');
        }

        $computed = compute_class_reports($pdo, $userId, $classId, $streamId, $scope, $profile);

        if (empty($computed['students'])) {
            die('No students found for this class.');
        }

        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 12,
        ]);

        if ($batch) {
            foreach ($computed['students'] as $index => $studentResult) {
                $data = assemble_report_data($computed, $studentResult, $profile, $options);
                $html = render_report_html($data, true);

                $mpdf->WriteHTML($html);

                if ($index < count($computed['students']) - 1) {
                    $mpdf->AddPage();
                }
            }

            $fileName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', trim($computed['class_name'] . '_' . $computed['stream_name'])) . '_Batch_Reports.pdf';
            $mpdf->Output($fileName, 'I');
            exit;
        }

        if ($studentId <= 0) {
            die('Missing student id.');
        }

        $selected = null;

        foreach ($computed['students'] as $result) {
            if ((int) $result['student']['id'] === $studentId) {
                $selected = $result;
                break;
            }
        }

        if (!$selected) {
            die('Student not found in this class.');
        }

        $data = assemble_report_data($computed, $selected, $profile, $options);
        $html = render_report_html($data, true);

        $mpdf->WriteHTML($html);

        $fileName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $selected['student']['full_name']) . '_Report_Card.pdf';
        $mpdf->Output($fileName, 'I');
        exit;
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}

if ($isPublic) {
    http_response_code(403);
    die('This link can only be used to view the PDF report.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Academic Report Cards</title>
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
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <div id="toast-region"></div>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Report</span> Cards
                </h2>
                <p class="text-sm text-gray-500 mt-1">Generate, customize, and deliver terminal report cards via SMS and downloadable mPDF documents</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                <button onclick="openSmsModal(0)" class="bg-amber-600 hover:bg-amber-700 text-white px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-chat-3-line text-lg"></i> Send SMS Links
                </button>

                <a id="batch-pdf-btn" href="#" target="_blank" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-printer-line text-lg"></i> Batch Print mPDF (A4)
                </a>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="academics.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
            <a href="classes.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Classes</a>
            <a href="subjects.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Subjects</a>
            <a href="exams.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Examinations</a>
            <a href="marks.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Marks Entries</a>
            <a href="reports.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Report Cards</a>
            <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
        </nav>

        <!-- Customization -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                <i class="ri-settings-3-line text-primary"></i> Report Card Customization & Scope Settings
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Target Class</label>
                    <select id="report-class" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Assessment Scope</label>
                    <select id="report-exam" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Report Theme Colour</label>
                    <input type="color" id="theme-color" value="#0d9488" class="w-full h-[42px] border rounded px-2 py-1 bg-gray-50">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Next Term Begins</label>
                    <input type="date" id="next-term" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                </div>
            </div>

            <div class="pt-3 border-t border-gray-100 grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-gray-700">
                    <input type="checkbox" id="toggle-rank" checked class="accent-primary rounded"> Class Rank & Position
                </label>

                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-gray-700">
                    <input type="checkbox" id="toggle-photo" checked class="accent-primary rounded"> Include Student Photo
                </label>

                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-gray-700">
                    <input type="checkbox" id="toggle-signature" checked class="accent-primary rounded"> Headteacher Signature
                </label>

                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-gray-700">
                    <input type="checkbox" id="toggle-remark" checked class="accent-primary rounded"> Class Teacher Remark
                </label>

                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-gray-700">
                    <input type="checkbox" id="toggle-next-term" checked class="accent-primary rounded"> Next Term Begins
                </label>
            </div>
        </div>

        <!-- Reports List -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden mb-8 animate-fade-in-up">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="font-bold text-gray-700 uppercase tracking-wide" id="reports-list-label">Generated Reports List</span>
                <span class="text-gray-500">Total: <strong class="text-primary" id="reports-total-label">0 Students</strong></span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4">Student Name & Adm</th>
                            <th class="py-3 px-4 text-center">Aggregate / Average</th>
                            <th class="py-3 px-4 text-center">Parent Mobile</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="reports-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td colspan="4" class="py-8 text-center text-gray-400 text-sm">Select a class to load students.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Preview Modal -->
    <div id="report-preview-modal" class="fixed inset-0 bg-black bg-opacity-70 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-5xl max-h-[95vh] flex flex-col overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-eye-line"></i> Report Preview
                </h3>

                <div class="flex items-center gap-2">
                    <a id="preview-pdf-btn" href="#" target="_blank" class="bg-white text-primary px-3 py-1.5 rounded text-xs font-bold flex items-center gap-1 hover:bg-teal-50 transition-colors">
                        <i class="ri-download-2-line"></i> Generate mPDF
                    </a>

                    <button onclick="closeModal('report-preview-modal')" class="text-white hover:text-gray-200 transition-colors">
                        <i class="ri-close-line text-2xl"></i>
                    </button>
                </div>
            </div>

            <div class="flex-1 overflow-auto bg-gray-100">
                <iframe id="preview-frame" class="w-full h-[75vh] border-0 bg-white"></iframe>
            </div>
        </div>
    </div>

    <!-- SMS Modal -->
    <div id="sms-broadcast-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up">
            <div class="bg-amber-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-chat-3-line"></i> SMS Report Cards Broadcast</h3>
                <button onclick="closeModal('sms-broadcast-modal')" class="text-white hover:text-gray-200"><i class="ri-close-line text-xl"></i></button>
            </div>

            <form id="sms-form" class="p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <input type="hidden" id="sms-student-id" name="student_id" value="0">

                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Recipients Scope</label>
                    <input type="text" id="sms-recipients" readonly class="w-full border rounded px-3 py-2 text-sm bg-gray-100 font-semibold text-gray-700">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">SMS Template</label>
                    <textarea id="sms-template" name="template" rows="4" class="w-full border rounded p-3 text-sm focus:outline-none focus:border-amber-600">Dear Parent, the report card for {STUDENT_NAME} is available. View/Download official PDF here: {LINK}</textarea>
                    <p class="text-[10px] text-gray-400 mt-1">Placeholders: {STUDENT_NAME}, {LINK}, {CLASS}, {ADMISSION}. Messages are queued to SMS outbox.</p>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button type="button" onclick="closeModal('sms-broadcast-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 hover:bg-gray-100">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-amber-600 text-white rounded text-sm font-medium hover:bg-amber-700 shadow">Generate & Queue SMS Links</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let meta = {
            profile: {},
            class_options: [],
            exam_sets: [],
            default_next_term: '',
            default_theme: '#0d9488'
        };

        let currentStudents = [];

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

        function getClassSelection() {
            const value = document.getElementById('report-class').value || '';
            const parts = value.split('_');

            return {
                class_id: Number(parts[0] || 0),
                stream_id: Number(parts[1] || 0)
            };
        }

        function getScope() {
            return document.getElementById('report-exam').value || 'CUMULATIVE';
        }

        function getThemeColor() {
            return document.getElementById('theme-color').value || '#0d9488';
        }

        function getNextTerm() {
            return document.getElementById('next-term').value || '';
        }

        function getToggles() {
            return {
                rank: document.getElementById('toggle-rank').checked ? 1 : 0,
                photo: document.getElementById('toggle-photo').checked ? 1 : 0,
                signature: document.getElementById('toggle-signature').checked ? 1 : 0,
                remark: document.getElementById('toggle-remark').checked ? 1 : 0,
                next_term_toggle: document.getElementById('toggle-next-term').checked ? 1 : 0
            };
        }

        function buildReportParams(studentId = null, batch = false) {
            const sel = getClassSelection();
            const toggles = getToggles();

            const params = new URLSearchParams();

            if (batch) params.set('batch', '1');
            if (studentId) params.set('student_id', studentId);

            params.set('class_id', sel.class_id);
            params.set('stream_id', sel.stream_id);
            params.set('scope', getScope());

            params.set('rank', toggles.rank);
            params.set('photo', toggles.photo);
            params.set('signature', toggles.signature);
            params.set('remark', toggles.remark);
            params.set('next_term_toggle', toggles.next_term_toggle);
            params.set('next_term', getNextTerm());
            params.set('theme_color', getThemeColor());

            return params;
        }

        function updatePdfLinks() {
            const batchParams = buildReportParams(null, true);
            batchParams.set('action', 'pdf');
            document.getElementById('batch-pdf-btn').href = 'reports.php?' + batchParams.toString();
        }

        async function loadMeta() {
            const data = await api('meta');

            if (!data.ok) {
                toast(data.error || 'Could not load report settings.', true);
                return;
            }

            meta = data;

            populateClassSelect();
            populateScopeSelect();

            document.getElementById('next-term').value = meta.default_next_term || '';
            document.getElementById('theme-color').value = meta.default_theme || '#0d9488';

            await refreshAll();
        }

        function populateClassSelect() {
            const select = document.getElementById('report-class');
            const current = select.value;

            select.innerHTML = meta.class_options.length
                ? meta.class_options.map(opt => `<option value="${opt.value}">${escapeHtml(opt.label)}</option>`).join('')
                : '<option value="">No classes found</option>';

            if (current) select.value = current;
        }

        function populateScopeSelect() {
            const select = document.getElementById('report-exam');
            const current = select.value;

            const cumulativeLabel = `${meta.profile.active_term || 'Term'} Cumulative (${meta.profile.academic_year || new Date().getFullYear()})`;

            select.innerHTML = `<option value="CUMULATIVE">${escapeHtml(cumulativeLabel)}</option>` +
                meta.exam_sets.map(exam => {
                    const label = `${exam.title} (${exam.short_code}) • ${exam.term} ${exam.academic_year}`;
                    return `<option value="${exam.id}">${escapeHtml(label)}</option>`;
                }).join('');

            if (current) select.value = current;
        }

        async function refreshAll() {
            await loadStudents();
            updatePdfLinks();
        }

        async function loadStudents() {
            const sel = getClassSelection();
            const tbody = document.getElementById('reports-tbody');

            if (!sel.class_id) {
                tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-gray-400 text-sm">Select a class to load students.</td></tr>';
                document.getElementById('reports-list-label').textContent = 'Generated Reports List';
                document.getElementById('reports-total-label').textContent = '0 Students';
                currentStudents = [];
                return;
            }

            tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-gray-400 text-sm">Loading students&hellip;</td></tr>';

            const query = `&class_id=${sel.class_id}&stream_id=${sel.stream_id}&scope=${encodeURIComponent(getScope())}`;
            const data = await api('students', { query });

            if (!data.ok) {
                tbody.innerHTML = `<tr><td colspan="4" class="py-8 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load students.')}</td></tr>`;
                currentStudents = [];
                return;
            }

            currentStudents = data.students;

            const label = `${data.class_name || 'Class'}${data.stream_name ? ' ' + data.stream_name : ''}`;
            document.getElementById('reports-list-label').textContent = `Generated Reports List — ${label} (${data.total} Students)`;
            document.getElementById('reports-total-label').textContent = `${data.total} Students`;

            renderStudentsTable(currentStudents);
        }

        function renderStudentsTable(students) {
            const tbody = document.getElementById('reports-tbody');

            if (!students.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-gray-400 text-sm">No students found for this class.</td></tr>';
                return;
            }

            tbody.innerHTML = students.map(student => {
                const pdfParams = buildReportParams(student.id);
                pdfParams.set('action', 'pdf');

                return `
                    <tr class="hover:bg-teal-50/40 transition-colors">
                        <td class="py-3 px-4">
                            <div class="font-bold text-gray-900">${escapeHtml(student.full_name)}</div>
                            <div class="text-xs font-mono text-gray-400">${escapeHtml(student.admission_number || '')}</div>
                        </td>

                        <td class="py-3 px-4 text-center font-bold text-primary">
                            ${student.aggregate_label ? escapeHtml(student.aggregate_label) : ''}
                        </td>

                        <td class="py-3 px-4 text-center font-mono text-xs">
                            ${escapeHtml(student.guardian_phone || '')}
                        </td>

                        <td class="py-3 px-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button onclick="openPreview(${student.id})" class="p-1.5 text-gray-600 hover:text-primary hover:bg-gray-100 rounded" title="Preview Report Card">
                                    <i class="ri-eye-line text-lg"></i>
                                </button>

                                <a href="reports.php?${pdfParams.toString()}" target="_blank" class="p-1.5 text-gray-600 hover:text-teal-700 hover:bg-gray-100 rounded" title="Download A4 mPDF">
                                    <i class="ri-file-pdf-2-line text-lg"></i>
                                </a>

                                <button onclick="openSmsModal(${student.id})" class="p-1.5 text-amber-600 hover:bg-amber-50 rounded" title="Send SMS Link">
                                    <i class="ri-send-plane-fill text-lg"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function openPreview(studentId) {
            const previewParams = buildReportParams(studentId);
            previewParams.set('action', 'preview');

            const pdfParams = buildReportParams(studentId);
            pdfParams.set('action', 'pdf');

            document.getElementById('preview-frame').src = 'reports.php?' + previewParams.toString();
            document.getElementById('preview-pdf-btn').href = 'reports.php?' + pdfParams.toString();

            openModal('report-preview-modal');
        }

        function openSmsModal(studentId = 0) {
            const student = currentStudents.find(s => s.id === studentId);

            document.getElementById('sms-student-id').value = studentId || 0;

            if (student) {
                document.getElementById('sms-recipients').value = `Single Student: ${student.full_name} (${student.guardian_phone || 'No phone'})`;
            } else {
                const classSelect = document.getElementById('report-class');
                const label = classSelect.options[classSelect.selectedIndex]?.text || 'Selected class';
                document.getElementById('sms-recipients').value = `${label} Parents (${currentStudents.length} Students)`;
            }

            openModal('sms-broadcast-modal');
        }

        document.getElementById('sms-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const sel = getClassSelection();
            const fd = new FormData(e.currentTarget);

            fd.append('class_id', sel.class_id);
            fd.append('stream_id', sel.stream_id);
            fd.append('scope', getScope());

            const data = await api('sms_links', { body: fd });

            if (!data.ok) {
                toast(data.error || 'Could not generate SMS links.', true);
                return;
            }

            toast(data.message || 'SMS links generated and queued.');
            closeModal('sms-broadcast-modal');
        });

        document.getElementById('report-class').addEventListener('change', refreshAll);
        document.getElementById('report-exam').addEventListener('change', refreshAll);
        document.getElementById('theme-color').addEventListener('input', updatePdfLinks);
        document.getElementById('next-term').addEventListener('change', updatePdfLinks);

        document.getElementById('toggle-rank').addEventListener('change', updatePdfLinks);
        document.getElementById('toggle-photo').addEventListener('change', updatePdfLinks);
        document.getElementById('toggle-signature').addEventListener('change', updatePdfLinks);
        document.getElementById('toggle-remark').addEventListener('change', updatePdfLinks);
        document.getElementById('toggle-next-term').addEventListener('change', updatePdfLinks);

        document.addEventListener('DOMContentLoaded', loadMeta);
    </script>
</body>
</html>