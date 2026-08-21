<?php
 
if (!isset($pdo) || !($pdo instanceof PDO)) {
    return;
}

if (empty($_SESSION['user_id'])) {
    return;
}

$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');

$allowedExpiredScripts = [
    'subscription.php',
    'logout.php',
    'login.php',
    'school_login.php',
];

if (in_array($currentScript, $allowedExpiredScripts, true)) {
    return;
}

if (!function_exists('subscription_guard_ensure_table')) {
    function subscription_guard_ensure_table(PDO $pdo): void
    {
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS subscriptions (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    user_id INT UNSIGNED NOT NULL,
                    plan_name VARCHAR(120) NOT NULL DEFAULT 'Pro Tier',
                    price DECIMAL(12,2) NOT NULL DEFAULT 250000,
                    currency VARCHAR(10) NOT NULL DEFAULT 'UGX',
                    billing_cycle VARCHAR(120) NOT NULL DEFAULT 'School Term (3 Months)',
                    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
                    started_at DATE NOT NULL,
                    next_payment_date DATE NOT NULL,
                    expires_at DATE NOT NULL,
                    expiry_warning_days INT UNSIGNED NOT NULL DEFAULT 7,
                    grace_days INT UNSIGNED NOT NULL DEFAULT 0,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE KEY uq_subscriptions_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (PDOException $e) {
            // Ignore.
        }
    }
}

if (!function_exists('subscription_guard_create_demo')) {
    function subscription_guard_create_demo(PDO $pdo, int $userId): void
    {
        $startedAt = date('Y-m-d', strtotime('-30 days'));
        $nextPaymentDate = date('Y-m-d', strtotime('+21 days'));
        $expiresAt = $nextPaymentDate;

        $stmt = $pdo->prepare("
            INSERT INTO subscriptions (
                user_id,
                plan_name,
                price,
                currency,
                billing_cycle,
                status,
                started_at,
                next_payment_date,
                expires_at,
                expiry_warning_days,
                grace_days
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $userId,
            'Pro Tier',
            250000,
            'UGX',
            'School Term (3 Months)',
            'ACTIVE',
            $startedAt,
            $nextPaymentDate,
            $expiresAt,
            7,
            0,
        ]);
    }
}

subscription_guard_ensure_table($pdo);

$subscriptionUserId = (int) $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("
        SELECT status, expires_at
        FROM subscriptions
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$subscriptionUserId]);
    $subscription = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$subscription) {
        subscription_guard_create_demo($pdo, $subscriptionUserId);
        return;
    }

    $manualStatus = strtoupper((string) ($subscription['status'] ?? 'ACTIVE'));
    $expiresAt = $subscription['expires_at'] ?? null;

    $isExpiredByStatus = $manualStatus === 'EXPIRED';
    $isExpiredByDate = $expiresAt && strtotime($expiresAt) < strtotime(date('Y-m-d'));

    if ($isExpiredByStatus || $isExpiredByDate) {
        header('Location: subscription.php?expired=1');
        exit;
    }
} catch (PDOException $e) {
    // Fail open if subscription check cannot run.
}