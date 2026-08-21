<?php
/**
 * Payroll Management
 * ---------------------------------------------------------------------
 * Backend: PDO/MySQL (connection provided by ../config.php as $pdo)
 * Auth:    Session based, scoped by $_SESSION['user_id'] (users.id)
 * Search:  Fuse.js (client-side, fed by the ?action=list JSON endpoint)
 * Tax:     Uganda URA monthly PAYE bands + 5% employee NSSF (statutory)
 * ---------------------------------------------------------------------
 */

declare(strict_types=1);
session_start();

require_once __DIR__ . '/../config.php'; // must expose a PDO instance in $pdo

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

const BANK_ACCOUNTS = [
    'STANCHART_MAIN'      => 'Standard Chartered - Main Operational Acc (***8812)',
    'CENTENARY_PAYROLL'   => 'Centenary Bank - Payroll Escrow (***0041)',
    'MOBILE_MONEY_BULK'   => 'MTN / Airtel Bulk Disbursements',
];

/* =========================================================================
   SCHEMA BOOTSTRAP
   Includes the base HR tables too (idempotent) so this page also works
   standalone on a fresh install, plus the payroll-specific tables.
   ========================================================================= */
function ensure_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS departments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            code VARCHAR(20) NOT NULL,
            is_teaching TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_dept_code (user_id, code),
            KEY idx_dept_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS roles (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            department_id INT UNSIGNED NOT NULL,
            title VARCHAR(150) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_role_dept (department_id),
            KEY idx_role_user (user_id),
            CONSTRAINT fk_role_department FOREIGN KEY (department_id)
                REFERENCES departments(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS employees (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            staff_id VARCHAR(30) NOT NULL,
            full_name VARCHAR(150) NOT NULL,
            department_id INT UNSIGNED NOT NULL,
            role_id INT UNSIGNED DEFAULT NULL,
            job_title VARCHAR(150) NOT NULL,
            employment_type ENUM('FULL_TIME','CONTRACT','PART_TIME') NOT NULL DEFAULT 'FULL_TIME',
            status ENUM('ACTIVE','ON_LEAVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
            primary_phone VARCHAR(30) NOT NULL,
            whatsapp_phone VARCHAR(30) DEFAULT NULL,
            email VARCHAR(150) DEFAULT NULL,
            hire_date DATE NOT NULL,
            nin_number VARCHAR(30) DEFAULT NULL,
            linked_user_id INT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_staff_id (user_id, staff_id),
            KEY idx_emp_dept (department_id),
            KEY idx_emp_role (role_id),
            KEY idx_emp_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_profile (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            basic_salary DECIMAL(14,2) NOT NULL DEFAULT 0,
            standing_allowance DECIMAL(14,2) NOT NULL DEFAULT 0,
            nssf_applicable TINYINT(1) NOT NULL DEFAULT 1,
            paye_exempt TINYINT(1) NOT NULL DEFAULT 0,
            bank_name VARCHAR(100) DEFAULT NULL,
            bank_account_number VARCHAR(50) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_profile_emp (user_id, employee_id),
            CONSTRAINT fk_profile_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS salary_advances (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            balance DECIMAL(14,2) NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_adv_emp (employee_id),
            KEY idx_adv_user (user_id),
            CONSTRAINT fk_adv_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_batches (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            period CHAR(7) NOT NULL COMMENT 'YYYY-MM',
            payment_date DATE NOT NULL,
            bank_account VARCHAR(40) NOT NULL,
            apply_paye TINYINT(1) NOT NULL DEFAULT 1,
            apply_nssf TINYINT(1) NOT NULL DEFAULT 1,
            deduct_advances TINYINT(1) NOT NULL DEFAULT 1,
            staff_count INT NOT NULL DEFAULT 0,
            gross_total DECIMAL(14,2) NOT NULL DEFAULT 0,
            deductions_total DECIMAL(14,2) NOT NULL DEFAULT 0,
            net_total DECIMAL(14,2) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_batch_period (user_id, period),
            KEY idx_batch_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payslips (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            batch_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            basic_pay DECIMAL(14,2) NOT NULL DEFAULT 0,
            allowances DECIMAL(14,2) NOT NULL DEFAULT 0,
            paye_deduction DECIMAL(14,2) NOT NULL DEFAULT 0,
            nssf_deduction DECIMAL(14,2) NOT NULL DEFAULT 0,
            advance_deduction DECIMAL(14,2) NOT NULL DEFAULT 0,
            other_deductions DECIMAL(14,2) NOT NULL DEFAULT 0,
            net_pay DECIMAL(14,2) NOT NULL DEFAULT 0,
            status ENUM('pending','processing','paid') NOT NULL DEFAULT 'pending',
            paid_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_payslip (batch_id, employee_id),
            KEY idx_payslip_user (user_id),
            KEY idx_payslip_emp (employee_id),
            CONSTRAINT fk_payslip_batch FOREIGN KEY (batch_id) REFERENCES payroll_batches(id) ON DELETE CASCADE,
            CONSTRAINT fk_payslip_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

try {
    ensure_schema($pdo);
} catch (Throwable $e) {
    http_response_code(500);
    die('Schema setup failed: ' . htmlspecialchars($e->getMessage()));
}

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

function money(float $n): string
{
    return 'UGX ' . number_format($n, 0);
}

/**
 * Uganda URA monthly PAYE tax bands (resident individuals).
 */
function calc_paye(float $chargeable): float
{
    if ($chargeable <= 235000) return 0.0;
    if ($chargeable <= 335000) return ($chargeable - 235000) * 0.10;
    if ($chargeable <= 410000) return 10000 + ($chargeable - 335000) * 0.20;
    $tax = 25000 + ($chargeable - 410000) * 0.30;
    if ($chargeable > 10000000) {
        $tax += ($chargeable - 10000000) * 0.10; // additional levy on high earners
    }
    return $tax;
}

function calc_nssf(float $basicSalary): float
{
    return $basicSalary * 0.05; // employee statutory contribution
}

function valid_period(string $p): bool
{
    return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p);
}

function period_label(string $period): string
{
    $ts = DateTime::createFromFormat('Y-m-d', $period . '-01');
    return $ts ? $ts->format('F Y') : $period;
}

/* =========================================================================
   NON-JSON ROUTES (CSV export / printable payslip) — handled before the
   generic JSON router since they need different response headers.
   ========================================================================= */
$rawAction = $_GET['action'] ?? null;

if ($rawAction === 'export_csv') {
    $period = str_field($_GET, 'period');
    if (!valid_period($period)) { http_response_code(422); die('Invalid period.'); }

    $batch = $pdo->prepare("SELECT id FROM payroll_batches WHERE user_id = ? AND period = ?");
    $batch->execute([$userId, $period]);
    $batchId = $batch->fetchColumn();
    if (!$batchId) { http_response_code(404); die('No payroll batch found for that period.'); }

    $stmt = $pdo->prepare("
        SELECT e.full_name, e.staff_id, p.bank_name, p.bank_account_number, ps.net_pay, ps.status
        FROM payslips ps
        JOIN employees e ON e.id = ps.employee_id
        LEFT JOIN payroll_profile p ON p.employee_id = e.id AND p.user_id = ps.user_id
        WHERE ps.batch_id = ? AND ps.user_id = ?
        ORDER BY e.full_name ASC
    ");
    $stmt->execute([$batchId, $userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payroll-batch-' . $period . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Employee Name', 'Staff ID', 'Bank Name', 'Account Number', 'Net Pay (UGX)', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['full_name'], $r['staff_id'], $r['bank_name'] ?: '', $r['bank_account_number'] ?: '',
            number_format((float) $r['net_pay'], 0, '.', ''), ucfirst($r['status']),
        ]);
    }
    fclose($out);
    exit;
}

if ($rawAction === 'payslip_print') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("
        SELECT ps.*, e.full_name, e.staff_id, e.job_title, d.name AS department_name, b.period, b.payment_date, b.bank_account
        FROM payslips ps
        JOIN employees e ON e.id = ps.employee_id
        JOIN departments d ON d.id = e.department_id
        JOIN payroll_batches b ON b.id = ps.batch_id
        WHERE ps.id = ? AND ps.user_id = ?
    ");
    $stmt->execute([$id, $userId]);
    $p = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$p) { http_response_code(404); die('Payslip not found.'); }

    $bankLabel = BANK_ACCOUNTS[$p['bank_account']] ?? $p['bank_account'];
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Pay Slip — <?= htmlspecialchars($p['full_name']) ?> — <?= htmlspecialchars(period_label($p['period'])) ?></title>
        <style>
            body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; padding: 2rem; max-width: 720px; margin: 0 auto; }
            h1 { color: #0d9488; font-size: 1.4rem; margin-bottom: 0; }
            .muted { color: #6b7280; font-size: 0.85rem; }
            table { width: 100%; border-collapse: collapse; margin-top: 1.5rem; }
            td { padding: 0.5rem 0.25rem; border-bottom: 1px solid #e5e7eb; font-size: 0.9rem; }
            td.label { color: #6b7280; }
            td.amount { text-align: right; font-family: monospace; }
            .net-row td { font-weight: bold; font-size: 1.1rem; color: #0d9488; border-top: 2px solid #0d9488; border-bottom: none; }
            .deduction { color: #dc2626; }
            .allowance { color: #059669; }
            @media print { body { padding: 0; } }
        </style>
    </head>
    <body onload="window.print()">
        <h1>Official Pay Slip</h1>
        <div class="muted"><?= htmlspecialchars(period_label($p['period'])) ?> &middot; Paid via <?= htmlspecialchars($bankLabel) ?></div>

        <table>
            <tr><td class="label">Employee</td><td class="amount"><?= htmlspecialchars($p['full_name']) ?></td></tr>
            <tr><td class="label">Staff ID</td><td class="amount"><?= htmlspecialchars($p['staff_id']) ?></td></tr>
            <tr><td class="label">Department</td><td class="amount"><?= htmlspecialchars($p['department_name']) ?></td></tr>
            <tr><td class="label">Designation</td><td class="amount"><?= htmlspecialchars($p['job_title']) ?></td></tr>
        </table>

        <table>
            <tr><td class="label">Basic Pay</td><td class="amount"><?= htmlspecialchars(money((float) $p['basic_pay'])) ?></td></tr>
            <tr><td class="label">Allowances</td><td class="amount allowance">+<?= htmlspecialchars(money((float) $p['allowances'])) ?></td></tr>
            <tr><td class="label">PAYE Tax</td><td class="amount deduction">-<?= htmlspecialchars(money((float) $p['paye_deduction'])) ?></td></tr>
            <tr><td class="label">NSSF (Employee 5%)</td><td class="amount deduction">-<?= htmlspecialchars(money((float) $p['nssf_deduction'])) ?></td></tr>
            <tr><td class="label">Salary Advance Recovery</td><td class="amount deduction">-<?= htmlspecialchars(money((float) $p['advance_deduction'])) ?></td></tr>
            <?php if ((float) $p['other_deductions'] > 0): ?>
            <tr><td class="label">Other Deductions</td><td class="amount deduction">-<?= htmlspecialchars(money((float) $p['other_deductions'])) ?></td></tr>
            <?php endif; ?>
            <tr class="net-row"><td>Net Pay</td><td class="amount"><?= htmlspecialchars(money((float) $p['net_pay'])) ?></td></tr>
        </table>

        <p class="muted" style="margin-top:2rem;">Status: <?= htmlspecialchars(ucfirst($p['status'])) ?><?= $p['paid_at'] ? ' on ' . htmlspecialchars(date('d M Y', strtotime($p['paid_at']))) : '' ?>. This is a system-generated pay slip.</p>
    </body>
    </html>
    <?php
    exit;
}

/* =========================================================================
   AJAX ROUTER (JSON)
   ========================================================================= */
$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    if ($action === 'list') {
        $period = str_field($_GET, 'period') ?: date('Y-m');
        if (!valid_period($period)) $period = date('Y-m');

        $periodsStmt = $pdo->prepare("SELECT DISTINCT period FROM payroll_batches WHERE user_id = ? ORDER BY period DESC");
        $periodsStmt->execute([$userId]);
        $periods = $periodsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array(date('Y-m'), $periods, true)) array_unshift($periods, date('Y-m'));

        $batchStmt = $pdo->prepare("SELECT * FROM payroll_batches WHERE user_id = ? AND period = ?");
        $batchStmt->execute([$userId, $period]);
        $batch = $batchStmt->fetch(PDO::FETCH_ASSOC);

        $payslips = [];
        if ($batch) {
            $psStmt = $pdo->prepare("
                SELECT ps.id, ps.basic_pay, ps.allowances, ps.paye_deduction, ps.nssf_deduction,
                       ps.advance_deduction, ps.other_deductions, ps.net_pay, ps.status, ps.paid_at,
                       e.id AS employee_id, e.staff_id, e.full_name, d.name AS department_name
                FROM payslips ps
                JOIN employees e ON e.id = ps.employee_id
                JOIN departments d ON d.id = e.department_id
                WHERE ps.batch_id = ? AND ps.user_id = ?
                ORDER BY e.full_name ASC
            ");
            $psStmt->execute([$batch['id'], $userId]);
            $payslips = $psStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $eligible = $pdo->prepare("
            SELECT COUNT(*) FROM employees e
            JOIN payroll_profile p ON p.employee_id = e.id AND p.user_id = e.user_id
            WHERE e.user_id = ? AND e.status = 'ACTIVE'
        ");
        $eligible->execute([$userId]);
        $eligibleCount = (int) $eligible->fetchColumn();

        $missing = $pdo->prepare("
            SELECT e.id, e.staff_id, e.full_name FROM employees e
            LEFT JOIN payroll_profile p ON p.employee_id = e.id AND p.user_id = e.user_id
            WHERE e.user_id = ? AND e.status = 'ACTIVE' AND p.id IS NULL
            ORDER BY e.full_name ASC
        ");
        $missing->execute([$userId]);
        $missingProfiles = $missing->fetchAll(PDO::FETCH_ASSOC);

        $stats = [
            'budget'      => $batch ? (float) $batch['gross_total'] : 0,
            'disbursed'   => 0,
            'deductions'  => $batch ? (float) $batch['deductions_total'] : 0,
            'pending'     => 0,
        ];
        foreach ($payslips as $p) {
            if ($p['status'] === 'paid') $stats['disbursed'] += (float) $p['net_pay'];
            else $stats['pending']++;
        }

        json_out([
            'ok' => true,
            'period' => $period,
            'period_label' => period_label($period),
            'periods' => $periods,
            'batch' => $batch,
            'payslips' => $payslips,
            'eligible_count' => $eligibleCount,
            'missing_profiles' => $missingProfiles,
            'bank_accounts' => BANK_ACCOUNTS,
            'stats' => $stats,
        ]);
    }

    if ($action === 'eligible_count') {
        $period = str_field($_GET, 'period');
        if (!valid_period($period)) json_out(['ok' => false, 'error' => 'Invalid period.'], 422);

        $existing = $pdo->prepare("SELECT id FROM payroll_batches WHERE user_id = ? AND period = ?");
        $existing->execute([$userId, $period]);
        $alreadyRun = (bool) $existing->fetchColumn();

        $eligible = $pdo->prepare("
            SELECT COUNT(*) FROM employees e
            JOIN payroll_profile p ON p.employee_id = e.id AND p.user_id = e.user_id
            WHERE e.user_id = ? AND e.status = 'ACTIVE'
        ");
        $eligible->execute([$userId]);

        json_out(['ok' => true, 'count' => (int) $eligible->fetchColumn(), 'already_run' => $alreadyRun]);
    }

    if ($action === 'employees_list') {
        $stmt = $pdo->prepare("
            SELECT e.id, e.staff_id, e.full_name, d.name AS department_name,
                   p.basic_salary, p.standing_allowance, p.nssf_applicable, p.paye_exempt,
                   p.bank_name, p.bank_account_number
            FROM employees e
            JOIN departments d ON d.id = e.department_id
            LEFT JOIN payroll_profile p ON p.employee_id = e.id AND p.user_id = e.user_id
            WHERE e.user_id = ? AND e.status != 'INACTIVE'
            ORDER BY e.full_name ASC
        ");
        $stmt->execute([$userId]);
        json_out(['ok' => true, 'employees' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($action === 'save_profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $basicSalary = (float) ($_POST['basic_salary'] ?? 0);
        $standingAllowance = (float) ($_POST['standing_allowance'] ?? 0);
        $nssfApplicable = isset($_POST['nssf_applicable']) ? 1 : 0;
        $payeExempt = isset($_POST['paye_exempt']) ? 1 : 0;
        $bankName = str_field($_POST, 'bank_name') ?: null;
        $bankAccountNumber = str_field($_POST, 'bank_account_number') ?: null;

        if ($employeeId <= 0 || $basicSalary <= 0) {
            json_out(['ok' => false, 'error' => 'A valid employee and basic salary are required.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
        $own->execute([$employeeId, $userId]);
        if (!$own->fetchColumn()) json_out(['ok' => false, 'error' => 'Employee not found.'], 404);

        $stmt = $pdo->prepare("
            INSERT INTO payroll_profile
                (user_id, employee_id, basic_salary, standing_allowance, nssf_applicable, paye_exempt, bank_name, bank_account_number)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
                basic_salary = VALUES(basic_salary),
                standing_allowance = VALUES(standing_allowance),
                nssf_applicable = VALUES(nssf_applicable),
                paye_exempt = VALUES(paye_exempt),
                bank_name = VALUES(bank_name),
                bank_account_number = VALUES(bank_account_number)
        ");
        $stmt->execute([$userId, $employeeId, $basicSalary, $standingAllowance, $nssfApplicable, $payeExempt, $bankName, $bankAccountNumber]);

        json_out(['ok' => true, 'message' => 'Salary profile saved.']);
    }

    if ($action === 'add_advance' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        $reason = str_field($_POST, 'reason') ?: null;

        if ($employeeId <= 0 || $amount <= 0) {
            json_out(['ok' => false, 'error' => 'A valid employee and amount are required.'], 422);
        }
        $own = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
        $own->execute([$employeeId, $userId]);
        if (!$own->fetchColumn()) json_out(['ok' => false, 'error' => 'Employee not found.'], 404);

        $stmt = $pdo->prepare("INSERT INTO salary_advances (user_id, employee_id, amount, balance, reason) VALUES (?,?,?,?,?)");
        $stmt->execute([$userId, $employeeId, $amount, $amount, $reason]);

        json_out(['ok' => true, 'message' => 'Salary advance recorded.']);
    }

    if ($action === 'run_batch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $period = str_field($_POST, 'payroll_period');
        $paymentDate = str_field($_POST, 'payment_date');
        $bankAccount = str_field($_POST, 'bank_account');
        $applyPaye = isset($_POST['apply_paye']) ? 1 : 0;
        $applyNssf = isset($_POST['apply_nssf']) ? 1 : 0;
        $deductAdvances = isset($_POST['deduct_advances']) ? 1 : 0;

        $errors = [];
        if (!valid_period($period)) $errors[] = 'A valid payroll period is required.';
        if (!$paymentDate || !DateTime::createFromFormat('Y-m-d', $paymentDate)) $errors[] = 'A valid disbursement date is required.';
        if (!array_key_exists($bankAccount, BANK_ACCOUNTS)) $errors[] = 'Please select a valid payment channel.';
        if ($errors) json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);

        $existing = $pdo->prepare("SELECT id FROM payroll_batches WHERE user_id = ? AND period = ?");
        $existing->execute([$userId, $period]);
        if ($existing->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Payroll for ' . period_label($period) . ' has already been run.'], 422);
        }

        $empStmt = $pdo->prepare("
            SELECT e.id AS employee_id, p.basic_salary, p.standing_allowance, p.nssf_applicable, p.paye_exempt
            FROM employees e
            JOIN payroll_profile p ON p.employee_id = e.id AND p.user_id = e.user_id
            WHERE e.user_id = ? AND e.status = 'ACTIVE'
        ");
        $empStmt->execute([$userId]);
        $employees = $empStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$employees) {
            json_out(['ok' => false, 'error' => 'No active employees have a configured salary profile yet. Set up pay profiles first.'], 422);
        }

        try {
            $pdo->beginTransaction();

            $insBatch = $pdo->prepare("
                INSERT INTO payroll_batches (user_id, period, payment_date, bank_account, apply_paye, apply_nssf, deduct_advances)
                VALUES (?,?,?,?,?,?,?)
            ");
            $insBatch->execute([$userId, $period, $paymentDate, $bankAccount, $applyPaye, $applyNssf, $deductAdvances]);
            $batchId = (int) $pdo->lastInsertId();

            $insPayslip = $pdo->prepare("
                INSERT INTO payslips
                    (user_id, batch_id, employee_id, basic_pay, allowances, paye_deduction, nssf_deduction, advance_deduction, net_pay, status)
                VALUES (?,?,?,?,?,?,?,?,?, 'pending')
            ");
            $advSelect = $pdo->prepare("SELECT id, balance FROM salary_advances WHERE user_id = ? AND employee_id = ? AND balance > 0 ORDER BY created_at ASC");
            $advUpdate = $pdo->prepare("UPDATE salary_advances SET balance = ? WHERE id = ?");

            $grossTotal = 0.0;
            $deductionsTotal = 0.0;
            $netTotal = 0.0;

            foreach ($employees as $e) {
                $basic = (float) $e['basic_salary'];
                $allowance = (float) $e['standing_allowance'];
                $gross = $basic + $allowance;

                $paye = ($applyPaye && !((int) $e['paye_exempt'])) ? calc_paye($gross) : 0.0;
                $nssf = ($applyNssf && (int) $e['nssf_applicable']) ? calc_nssf($basic) : 0.0;

                $advanceDeduction = 0.0;
                if ($deductAdvances) {
                    $advSelect->execute([$userId, $e['employee_id']]);
                    $advances = $advSelect->fetchAll(PDO::FETCH_ASSOC);
                    $cap = $basic * 0.30; // never recover more than 30% of basic pay in one run
                    foreach ($advances as $adv) {
                        if ($advanceDeduction >= $cap) break;
                        $take = min((float) $adv['balance'], $cap - $advanceDeduction);
                        if ($take <= 0) continue;
                        $advanceDeduction += $take;
                        $advUpdate->execute([(float) $adv['balance'] - $take, $adv['id']]);
                    }
                }

                $net = $gross - $paye - $nssf - $advanceDeduction;

                $insPayslip->execute([
                    $userId, $batchId, $e['employee_id'], $basic, $allowance, $paye, $nssf, $advanceDeduction, $net,
                ]);

                $grossTotal += $gross;
                $deductionsTotal += ($paye + $nssf + $advanceDeduction);
                $netTotal += $net;
            }

            $updBatch = $pdo->prepare("
                UPDATE payroll_batches SET staff_count = ?, gross_total = ?, deductions_total = ?, net_total = ? WHERE id = ?
            ");
            $updBatch->execute([count($employees), $grossTotal, $deductionsTotal, $netTotal, $batchId]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            json_out(['ok' => false, 'error' => 'Payroll run failed: ' . $e->getMessage()], 500);
        }

        json_out([
            'ok' => true,
            'message' => 'Payroll executed for ' . period_label($period) . ' (' . count($employees) . ' staff members).',
            'period' => $period,
        ]);
    }

    if ($action === 'mark_paid' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);

        $own = $pdo->prepare("SELECT id, status FROM payslips WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);
        $row = $own->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['ok' => false, 'error' => 'Payslip not found.'], 404);
        if ($row['status'] === 'paid') json_out(['ok' => false, 'error' => 'This payslip is already marked as paid.'], 422);

        $stmt = $pdo->prepare("UPDATE payslips SET status = 'paid', paid_at = NOW() WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);

        json_out(['ok' => true, 'message' => 'Payment marked as disbursed.']);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Payroll Management</title>
 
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
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    .animate-fade-in-up { animation: fadeInUp 0.8s ease-out forwards; }
    .animate-fade-in { animation: fadeIn 0.8s ease-out forwards; }

    .table-row-hover:hover {
      background-color: rgba(20, 184, 166, 0.05);
    }
    .stat-card {
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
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
    .badge-paid {
      background-color: #dcfce7;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .badge-pending {
      background-color: #fef3c7;
      color: #b45309;
      border: 1px solid #fde68a;
    }
    .badge-processing {
      background-color: #e0f2fe;
      color: #0369a1;
      border: 1px solid #bae6fd;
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
    .money-val {
      font-family: monospace;
      font-weight: 700;
    }
    .icon-btn-inline {
      font-size: 0.7rem;
      color: #0d9488;
      font-weight: 700;
      cursor: pointer;
      text-transform: none;
      letter-spacing: normal;
    }
    .icon-btn-inline:hover { text-decoration: underline; }
    #toast-region {
      position: fixed; top: 1rem; right: 1rem; z-index: 100;
      display: flex; flex-direction: column; gap: 0.5rem;
    }
    .toast {
      padding: 0.75rem 1rem; border-radius: 0.375rem; font-size: 0.85rem; font-weight: 600;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.15); animation: fadeIn 0.25s ease-out forwards;
      max-width: 340px;
    }
    .toast-success { background: #0d9488; color: white; }
    .toast-error { background: #dc2626; color: white; }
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
                    <span class="text-primary opacity-100">Payroll</span> Management
                </h2>
                <p class="text-sm text-gray-500 mt-1">Process staff salaries, manage statutory deductions (PAYE, NSSF), and issue pay slips</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="exportCsv()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-file-excel-2-line text-base text-green-700"></i> Export Bank Batch (.CSV)
                </button>
                <button onclick="openRunPayrollModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-bank-card-line text-lg"></i> Run Monthly Payroll
                </button>
            </div>
        </div>

        <!-- Navigation Tabs for Employee Management -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="employees.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Employees Directory</a>
            <a href="payroll.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Payroll Management</a>
            <a href="leave_attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Leave & Attendance</a>
            <a href="departments.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Departments & Roles</a>
            <a href="appraisals.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Performance & Appraisals</a>
            <a href="document_center.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Document Center</a>
        </nav>

        <!-- Missing profile warning -->
        <div id="missing-profile-banner" class="hidden mb-4 bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-lg p-3 flex items-center justify-between gap-3 animate-fade-in">
            <div class="flex items-center gap-2"><i class="ri-error-warning-line text-lg"></i> <span id="missing-profile-text"></span></div>
            <button onclick="openProfileModal()" class="text-xs font-bold uppercase text-amber-900 hover:underline whitespace-nowrap">Set up now</button>
        </div>

        <!-- Payroll Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <div class="text-xs text-gray-500 font-bold uppercase mb-1" id="stat-budget-label">Total Payroll Budget</div>
                <div class="text-2xl font-black text-gray-800 money-val" id="stat-budget">UGX 0</div>
            </div>
            <div class="stat-card bg-green-50 p-4 rounded-lg border border-green-200 shadow-sm">
                <div class="text-xs text-green-700 font-bold uppercase mb-1">Total Disbursed Net Pay</div>
                <div class="text-2xl font-black text-green-700 money-val" id="stat-disbursed">UGX 0</div>
            </div>
            <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
                <div class="text-xs text-blue-700 font-bold uppercase mb-1">Statutory Deductions (PAYE/NSSF)</div>
                <div class="text-2xl font-black text-blue-700 money-val" id="stat-deductions">UGX 0</div>
            </div>
            <div class="stat-card bg-amber-50 p-4 rounded-lg border border-amber-200 shadow-sm">
                <div class="text-xs text-amber-700 font-bold uppercase mb-1">Pending Disbursals</div>
                <div class="text-2xl font-black text-amber-700" id="stat-pending">0 Staff</div>
            </div>
        </div>

        <!-- Filter & Search Controls -->
        <div class="bg-white p-4 rounded-t-lg shadow-sm border-t border-l border-r border-gray-200 animate-fade-in-up delay-100 flex flex-col md:flex-row gap-4 justify-between items-center">
            <div class="flex-1 w-full md:w-auto relative">
                <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                <input type="text" id="search-input" placeholder="Search employee by name, ID, or bank account..." class="w-full pl-9 pr-4 py-2 border rounded text-sm bg-gray-50 focus:outline-none focus:border-primary">
            </div>
            <div class="flex flex-wrap gap-2 w-full md:w-auto items-center">
                <select id="filter-period" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary"></select>
                <select id="filter-status" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Payment Statuses</option>
                    <option value="paid">Paid</option>
                    <option value="processing">Processing</option>
                    <option value="pending">Pending</option>
                </select>
                <span class="icon-btn-inline whitespace-nowrap" onclick="openProfileModal()">+ Set Pay Profile</span>
                <span class="icon-btn-inline whitespace-nowrap" onclick="openAdvanceModal()">+ Record Advance</span>
            </div>
        </div>

        <!-- Payroll Data Table -->
        <div class="bg-white rounded-b-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up delay-200">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-64">Employee</th>
                            <th class="py-3 px-4">Basic Gross Pay</th>
                            <th class="py-3 px-4">Allowances</th>
                            <th class="py-3 px-4">Deductions (PAYE/NSSF)</th>
                            <th class="py-3 px-4">Net Salary</th>
                            <th class="py-3 px-4 w-28 text-center">Status</th>
                            <th class="py-3 px-4 w-24 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="payroll-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr><td colspan="7" class="py-8 text-center text-gray-400 text-sm">Loading payroll records&hellip;</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Table Pagination -->
            <div class="bg-gray-50 border-t border-gray-200 p-4 flex items-center justify-between text-xs text-gray-500">
                <div id="pagination-summary">Showing 0 of 0 salary records</div>
                <div class="flex items-center gap-1" id="pagination-controls"></div>
            </div>
        </div>

    </main>

    <!-- Modal: Run Payroll Batch -->
    <div id="run-payroll-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-bank-card-line"></i> Run Monthly Payroll Batch</h3>
                <button type="button" onclick="closeModal('run-payroll-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>

            <form id="run-payroll-form" class="p-6">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <div id="run-payroll-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Payroll Period *</label>
                        <input type="month" name="payroll_period" id="rp-period" required class="form-input font-bold text-primary">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Disbursement Date *</label>
                        <input type="date" name="payment_date" id="rp-payment_date" required class="form-input">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Payment Channel / Source Account *</label>
                        <select name="bank_account" id="rp-bank_account" required class="form-input"></select>
                    </div>

                    <div class="form-group md:col-span-2 bg-gray-50 p-3 rounded border border-gray-200 text-xs text-gray-600">
                        <div class="font-bold uppercase text-gray-700 mb-2">Automated Deduction Options</div>
                        <label class="flex items-center gap-2 mb-1.5 cursor-pointer">
                            <input type="checkbox" name="apply_paye" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                            Auto-calculate PAYE Tax according to URA Tax Bands
                        </label>
                        <label class="flex items-center gap-2 mb-1.5 cursor-pointer">
                            <input type="checkbox" name="apply_nssf" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                            Auto-deduct 5% Employee NSSF Contribution
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="deduct_advances" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                            Deduct active staff salary advances & welfare loans
                        </label>
                    </div>
                </div>

                <div class="flex justify-between items-center pt-6 mt-2 border-t border-gray-100">
                    <div class="text-xs text-gray-500 font-medium">
                        Targeting <span class="font-bold text-gray-800" id="rp-target-count">&mdash;</span>
                    </div>
                    <div class="flex gap-3">
                        <button type="button" onclick="closeModal('run-payroll-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                        <button type="submit" id="rp-submit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Execute Payroll</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Set Pay Profile -->
    <div id="profile-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-wallet-3-line"></i> Set Employee Pay Profile</h3>
                <button type="button" onclick="closeModal('profile-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            <form id="profile-form" class="p-6">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <div id="profile-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">Employee *</label>
                    <select name="employee_id" id="pf-employee_id" required class="form-input" onchange="onProfileEmployeeChange()"></select>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Basic Monthly Salary (UGX) *</label>
                        <input type="number" name="basic_salary" id="pf-basic_salary" min="0" step="1000" required class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Standing Allowance (UGX)</label>
                        <input type="number" name="standing_allowance" id="pf-standing_allowance" min="0" step="1000" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Bank Name</label>
                        <input type="text" name="bank_name" id="pf-bank_name" class="form-input" placeholder="e.g. Centenary Bank">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Account Number</label>
                        <input type="text" name="bank_account_number" id="pf-bank_account_number" class="form-input font-mono">
                    </div>
                </div>

                <div class="flex flex-col gap-1.5 text-xs text-gray-600 mb-2">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="nssf_applicable" id="pf-nssf_applicable" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                        Subject to 5% employee NSSF contribution
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="paye_exempt" id="pf-paye_exempt" class="rounded text-primary focus:ring-primary h-4 w-4">
                        Exempt from PAYE tax
                    </label>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('profile-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Profile</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Record Salary Advance -->
    <div id="advance-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-hand-coin-line"></i> Record Salary Advance</h3>
                <button type="button" onclick="closeModal('advance-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            <form id="advance-form" class="p-6">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <div id="advance-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>
                <div class="form-group">
                    <label class="form-label">Employee *</label>
                    <select name="employee_id" id="adv-employee_id" required class="form-input"></select>
                </div>
                <div class="form-group">
                    <label class="form-label">Amount (UGX) *</label>
                    <input type="number" name="amount" min="1" step="1000" required class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Reason</label>
                    <input type="text" name="reason" class="form-input" placeholder="e.g. School fees advance">
                </div>
                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('advance-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Advance</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/fuse.js/7.0.0/fuse.min.js"></script>
    <script>
    const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
    const BANK_ACCOUNTS = <?php echo json_encode(BANK_ACCOUNTS); ?>;

    /* ---------------------------------------------------------------
       State
       --------------------------------------------------------------- */
    let payslips = [];
    let employeesFull = [];
    let currentPeriod = null;
    let fuse = null;
    let currentPage = 1;
    const PAGE_SIZE = 8;

    /* ---------------------------------------------------------------
       Utilities
       --------------------------------------------------------------- */
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
    function fmtMoney(n) { return 'UGX ' + Math.round(n).toLocaleString('en-US'); }
    function toast(message, isError = false) {
        const region = document.getElementById('toast-region');
        const el = document.createElement('div');
        el.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
        el.textContent = message;
        region.appendChild(el);
        setTimeout(() => el.remove(), 3500);
    }
    function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

    async function api(action, opts = {}) {
        const isPost = !!opts.body;
        const url = isPost ? `?action=${encodeURIComponent(action)}` : `?action=${encodeURIComponent(action)}${opts.query || ''}`;
        const res = await fetch(url, {
            method: isPost ? 'POST' : 'GET',
            headers: isPost ? { 'X-CSRF-Token': CSRF_TOKEN } : {},
            body: opts.body,
        });
        let data;
        try { data = await res.json(); } catch { data = { ok: false, error: 'Unexpected server response.' }; }
        return data;
    }

    function statusBadge(status) {
        if (status === 'paid') return '<span class="badge badge-paid"><i class="ri-checkbox-circle-fill"></i> Paid</span>';
        if (status === 'processing') return '<span class="badge badge-processing"><i class="ri-loader-4-line"></i> Processing</span>';
        return '<span class="badge badge-pending"><i class="ri-time-line"></i> Pending</span>';
    }

    /* ---------------------------------------------------------------
       Data loading
       --------------------------------------------------------------- */
    async function loadData(period) {
        const data = await api('list', { query: period ? `&period=${period}` : '' });
        if (!data.ok) { toast(data.error || 'Could not load payroll data.', true); return; }

        currentPeriod = data.period;
        payslips = data.payslips;

        populatePeriodFilter(data.periods, data.period);
        renderStats(data);
        renderMissingProfileBanner(data.missing_profiles);

        fuse = new Fuse(payslips, {
            keys: ['full_name', 'staff_id', 'department_name'],
            threshold: 0.32,
            ignoreLocation: true,
        });

        applyFilters();
    }

    function populatePeriodFilter(periods, selected) {
        const sel = document.getElementById('filter-period');
        sel.innerHTML = periods.map(p => `<option value="${p}">${monthLabel(p)}</option>`).join('');
        sel.value = selected;
    }

    function monthLabel(period) {
        const [y, m] = period.split('-');
        const d = new Date(parseInt(y), parseInt(m) - 1, 1);
        return d.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }) + (period === new Date().toISOString().slice(0, 7) ? ' (Current)' : '');
    }

    function renderStats(data) {
        document.getElementById('stat-budget-label').textContent = `Total Payroll Budget (${data.period_label})`;
        document.getElementById('stat-budget').textContent = fmtMoney(data.stats.budget);
        document.getElementById('stat-disbursed').textContent = fmtMoney(data.stats.disbursed);
        document.getElementById('stat-deductions').textContent = fmtMoney(data.stats.deductions);
        document.getElementById('stat-pending').textContent = `${data.stats.pending} Staff`;
    }

    function renderMissingProfileBanner(missing) {
        const banner = document.getElementById('missing-profile-banner');
        if (!missing || !missing.length) { banner.classList.add('hidden'); return; }
        document.getElementById('missing-profile-text').textContent =
            `${missing.length} active staff member${missing.length > 1 ? 's' : ''} still need${missing.length > 1 ? '' : 's'} a salary profile before they can be paid.`;
        banner.classList.remove('hidden');
    }

    /* ---------------------------------------------------------------
       Filtering, search (Fuse.js), pagination
       --------------------------------------------------------------- */
    function applyFilters() {
        const term = document.getElementById('search-input').value.trim();
        const status = document.getElementById('filter-status').value;

        let list = term ? fuse.search(term).map(r => r.item) : payslips.slice();
        if (status) list = list.filter(p => p.status === status);

        currentPage = 1;
        renderResults(list);
    }

    let debounceTimer;
    function debouncedApplyFilters() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(applyFilters, 250);
    }

    let lastFilteredList = [];
    function renderResults(list) {
        lastFilteredList = list;
        const totalPages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
        currentPage = Math.min(currentPage, totalPages);
        const start = (currentPage - 1) * PAGE_SIZE;
        renderTable(list.slice(start, start + PAGE_SIZE));
        renderPagination(list.length, totalPages);
    }

    function renderTable(items) {
        const tbody = document.getElementById('payroll-tbody');
        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="py-10 text-center text-gray-400 text-sm">
                No payroll records for this period yet. Click <span class="font-semibold text-gray-500">"Run Monthly Payroll"</span> to generate pay slips.
            </td></tr>`;
            return;
        }
        tbody.innerHTML = items.map(p => {
            const deductions = (parseFloat(p.paye_deduction) + parseFloat(p.nssf_deduction) + parseFloat(p.advance_deduction) + parseFloat(p.other_deductions));
            const actionBtn = p.status === 'paid'
                ? `<button onclick="downloadPayslip(${p.id})" class="text-gray-400 hover:text-primary transition-colors" title="Download Pay Slip"><i class="ri-file-text-line text-lg"></i></button>`
                : `<button onclick="markPaid(${p.id})" class="text-gray-400 hover:text-primary transition-colors" title="Process Payment"><i class="ri-hand-coin-line text-lg"></i></button>`;

            return `
            <tr class="table-row-hover transition-colors">
                <td class="py-3 px-4">
                    <div class="font-bold text-gray-900">${escapeHtml(p.full_name)}</div>
                    <div class="font-mono text-[10px] text-gray-500">${escapeHtml(p.staff_id)} &bull; ${escapeHtml(p.department_name)}</div>
                </td>
                <td class="py-3 px-4 money-val text-gray-800">${fmtMoney(p.basic_pay)}</td>
                <td class="py-3 px-4 money-val text-emerald-700">+${fmtMoney(p.allowances)}</td>
                <td class="py-3 px-4 money-val text-red-600">-${fmtMoney(deductions)}</td>
                <td class="py-3 px-4 money-val font-bold text-primary">${fmtMoney(p.net_pay)}</td>
                <td class="py-3 px-4 text-center">${statusBadge(p.status)}</td>
                <td class="py-3 px-4 text-center">${actionBtn}</td>
            </tr>`;
        }).join('');
    }

    function renderPagination(total, totalPages) {
        const start = total === 0 ? 0 : (currentPage - 1) * PAGE_SIZE + 1;
        const end = Math.min(currentPage * PAGE_SIZE, total);
        document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} salary records`;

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

    function goToPage(p) { currentPage = p; renderResults(lastFilteredList); }

    /* ---------------------------------------------------------------
       Row actions
       --------------------------------------------------------------- */
    async function markPaid(id) {
        const fd = new FormData();
        fd.set('csrf_token', CSRF_TOKEN);
        fd.set('id', id);
        const data = await api('mark_paid', { body: fd });
        if (!data.ok) { toast(data.error || 'Could not process payment.', true); return; }
        toast(data.message);
        await loadData(currentPeriod);
    }

    function downloadPayslip(id) {
        window.open(`?action=payslip_print&id=${id}`, '_blank');
    }

    function exportCsv() {
        if (!currentPeriod) return;
        window.location.href = `?action=export_csv&period=${currentPeriod}`;
    }

    /* ---------------------------------------------------------------
       Run Payroll modal
       --------------------------------------------------------------- */
    function openRunPayrollModal() {
        document.getElementById('run-payroll-form').reset();
        document.getElementById('run-payroll-error').classList.add('hidden');

        const bankSel = document.getElementById('rp-bank_account');
        bankSel.innerHTML = Object.entries(BANK_ACCOUNTS).map(([k, v]) => `<option value="${k}">${escapeHtml(v)}</option>`).join('');

        document.getElementById('rp-period').value = currentPeriod || new Date().toISOString().slice(0, 7);
        document.getElementById('rp-payment_date').value = new Date().toISOString().split('T')[0];
        refreshTargetCount();
        openModal('run-payroll-modal');
    }

    async function refreshTargetCount() {
        const period = document.getElementById('rp-period').value;
        const label = document.getElementById('rp-target-count');
        if (!period) { label.textContent = '—'; return; }
        label.textContent = 'checking…';
        const data = await api('eligible_count', { query: `&period=${period}` });
        if (!data.ok) { label.textContent = '—'; return; }
        label.textContent = `${data.count} staff member${data.count === 1 ? '' : 's'}`;
        if (data.already_run) {
            label.innerHTML += ' <span class="text-red-600 font-bold">(already run!)</span>';
        }
    }
    document.getElementById('rp-period').addEventListener('change', refreshTargetCount);

    document.getElementById('run-payroll-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const errorBox = document.getElementById('run-payroll-error');
        errorBox.classList.add('hidden');
        const submitBtn = document.getElementById('rp-submit-btn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Processing...';

        const fd = new FormData(ev.target);
        const data = await api('run_batch', { body: fd });

        submitBtn.disabled = false;
        submitBtn.textContent = 'Execute Payroll';

        if (!data.ok) {
            errorBox.textContent = data.error || 'Could not run payroll.';
            errorBox.classList.remove('hidden');
            return;
        }
        toast(data.message);
        closeModal('run-payroll-modal');
        await loadData(data.period);
    });

    /* ---------------------------------------------------------------
       Pay profile modal
       --------------------------------------------------------------- */
    async function loadEmployeesFull() {
        const data = await api('employees_list');
        if (data.ok) employeesFull = data.employees;
    }

    function populateEmployeeSelect(selectId) {
        const sel = document.getElementById(selectId);
        sel.innerHTML = '<option value="">Select employee...</option>' +
            employeesFull.map(e => `<option value="${e.id}">${escapeHtml(e.full_name)} (${escapeHtml(e.staff_id)})</option>`).join('');
    }

    async function openProfileModal() {
        await loadEmployeesFull();
        populateEmployeeSelect('pf-employee_id');
        document.getElementById('profile-form').reset();
        document.getElementById('profile-error').classList.add('hidden');
        document.getElementById('pf-nssf_applicable').checked = true;
        openModal('profile-modal');
    }

    function onProfileEmployeeChange() {
        const id = document.getElementById('pf-employee_id').value;
        const emp = employeesFull.find(e => String(e.id) === String(id));
        if (!emp) return;
        document.getElementById('pf-basic_salary').value = emp.basic_salary || '';
        document.getElementById('pf-standing_allowance').value = emp.standing_allowance || '';
        document.getElementById('pf-bank_name').value = emp.bank_name || '';
        document.getElementById('pf-bank_account_number').value = emp.bank_account_number || '';
        document.getElementById('pf-nssf_applicable').checked = emp.nssf_applicable === null ? true : !!parseInt(emp.nssf_applicable);
        document.getElementById('pf-paye_exempt').checked = !!parseInt(emp.paye_exempt || 0);
    }

    document.getElementById('profile-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const errorBox = document.getElementById('profile-error');
        errorBox.classList.add('hidden');
        const fd = new FormData(ev.target);
        const data = await api('save_profile', { body: fd });
        if (!data.ok) { errorBox.textContent = data.error || 'Could not save profile.'; errorBox.classList.remove('hidden'); return; }
        toast(data.message);
        closeModal('profile-modal');
        await loadData(currentPeriod);
    });

    /* ---------------------------------------------------------------
       Salary advance modal
       --------------------------------------------------------------- */
    async function openAdvanceModal() {
        await loadEmployeesFull();
        populateEmployeeSelect('adv-employee_id');
        document.getElementById('advance-form').reset();
        document.getElementById('advance-error').classList.add('hidden');
        openModal('advance-modal');
    }

    document.getElementById('advance-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const errorBox = document.getElementById('advance-error');
        errorBox.classList.add('hidden');
        const fd = new FormData(ev.target);
        const data = await api('add_advance', { body: fd });
        if (!data.ok) { errorBox.textContent = data.error || 'Could not save advance.'; errorBox.classList.remove('hidden'); return; }
        toast(data.message);
        closeModal('advance-modal');
    });

    /* ---------------------------------------------------------------
       Wiring
       --------------------------------------------------------------- */
    document.getElementById('search-input').addEventListener('input', debouncedApplyFilters);
    document.getElementById('filter-status').addEventListener('change', applyFilters);
    document.getElementById('filter-period').addEventListener('change', (e) => loadData(e.target.value));

    document.addEventListener('DOMContentLoaded', () => loadData());
    </script>
</body>
</html>