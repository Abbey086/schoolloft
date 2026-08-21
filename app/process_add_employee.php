<?php
require_once "../config.php"; // Ensure PDO instance $pdo exists

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name          = trim($_POST['full_name'] ?? '');
    $staff_id           = trim($_POST['staff_id'] ?? '');
    $department_id      = trim($_POST['department_id'] ?? '');
    $job_title          = trim($_POST['job_title'] ?? '');
    $primary_phone      = trim($_POST['primary_phone'] ?? '');
    $whatsapp_phone     = trim($_POST['whatsapp_phone'] ?? '');
    $email              = trim($_POST['email'] ?? '');
    $employment_type    = trim($_POST['employment_type'] ?? 'FULL_TIME');
    $hire_date          = trim($_POST['hire_date'] ?? '');
    $nin_number         = trim($_POST['nin_number'] ?? '');
    $create_user_account= isset($_POST['create_user_account']);

    if (empty($full_name) || empty($staff_id) || empty($department_id) || empty($job_title) || empty($primary_phone) || empty($hire_date)) {
        header("Location: employees.php?error=" . urlencode("Please fill in all required fields."));
        exit;
    }

    try {
        $pdo->beginTransaction();

        // 1. Insert Employee Record
        $stmt = $pdo->prepare("INSERT INTO employees 
            (staff_id, full_name, department_id, job_title, primary_phone, whatsapp_phone, email, employment_type, hire_date, nin_number, status) 
            VALUES (:staff_id, :full_name, :department_id, :job_title, :primary_phone, :whatsapp_phone, :email, :employment_type, :hire_date, :nin_number, 'ACTIVE')");

        $stmt->execute([
            ':staff_id'        => $staff_id,
            ':full_name'       => $full_name,
            ':department_id'   => $department_id,
            ':job_title'       => $job_title,
            ':primary_phone'   => $primary_phone,
            ':whatsapp_phone'  => $whatsapp_phone ?: null,
            ':email'           => $email ?: null,
            ':employment_type' => $employment_type,
            ':hire_date'       => $hire_date,
            ':nin_number'      => $nin_number ?: null
        ]);

        $employee_id = $pdo->lastInsertId();

        // 2. Create Staff Portal Account if selected
        if ($create_user_account) {
            $portal_email = !empty($email) ? $email : strtolower(str_replace(' ', '', $staff_id)) . "@schoolloft.edu";
            $default_password = password_hash('Staff@123', PASSWORD_BCRYPT);

            $account_stmt = $pdo->prepare("INSERT INTO staff_accounts 
                (employee_id, email, password, role, status) 
                VALUES (:employee_id, :email, :password, 'STAFF', 'ACTIVE')");

            $account_stmt->execute([
                ':employee_id' => $employee_id,
                ':email'       => $portal_email,
                ':password'    => $default_password
            ]);
        }

        $pdo->commit();
        header("Location: employees.php?success=1");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        header("Location: employees.php?error=" . urlencode("Database error: " . $e->getMessage()));
        exit;
    }
}