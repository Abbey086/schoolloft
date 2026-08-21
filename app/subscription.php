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

function format_money(string $currency, float $amount): string
{
    if (strtoupper($currency) === 'UGX') {
        return 'UGX ' . number_format($amount, 0);
    }

    return $currency . ' ' . number_format($amount, 2);
}

/* =========================================================================
   SUBSCRIPTION TABLE / DEMO DATA
========================================================================= */

if (!function_exists('subscription_ensure_tables')) {
    function subscription_ensure_tables(PDO $pdo): void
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
            // Ignore if table already exists.
        }
    }
}

if (!function_exists('subscription_create_demo')) {
    function subscription_create_demo(PDO $pdo, int $userId): void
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

if (!function_exists('subscription_get_or_create_demo')) {
    function subscription_get_or_create_demo(PDO $pdo, int $userId): array
    {
        subscription_ensure_tables($pdo);

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM subscriptions
                WHERE user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                return $row;
            }

            subscription_create_demo($pdo, $userId);

            $stmt = $pdo->prepare("
                SELECT *
                FROM subscriptions
                WHERE user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$userId]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (PDOException $e) {
            return [];
        }
    }
}

if (!function_exists('subscription_compute_state')) {
    function subscription_compute_state(array $subscription): array
    {
        if (empty($subscription['expires_at'])) {
            return [
                'status' => 'EXPIRED',
                'label' => 'Expired',
                'days_left' => 0,
                'is_expired' => true,
                'is_expiring_soon' => false,
                'expires_at' => date('Y-m-d'),
                'next_payment_date' => date('Y-m-d'),
                'countdown_target' => date('Y-m-d') . 'T23:59:59',
                'progress' => 100,
            ];
        }

        $today = new DateTime(date('Y-m-d'));
        $expires = new DateTime($subscription['expires_at']);
        $start = !empty($subscription['started_at']) ? new DateTime($subscription['started_at']) : new DateTime(date('Y-m-d'));

        $diff = $today->diff($expires);
        $daysLeft = (int) $diff->format('%r%a');

        $warningDays = (int) ($subscription['expiry_warning_days'] ?? 7);

        if ($daysLeft < 0) {
            $status = 'EXPIRED';
            $label = 'Expired';
        } elseif ($daysLeft <= $warningDays) {
            $status = 'EXPIRING_SOON';
            $label = 'Expiring Soon';
        } else {
            $status = 'ACTIVE';
            $label = 'Active';
        }

        $totalDays = max(1, (int) $start->diff($expires)->days);
        $elapsedDays = (int) $start->diff($today)->days;

        if ($today > $expires) {
            $progress = 100;
        } elseif ($today < $start) {
            $progress = 0;
        } else {
            $progress = min(100, max(0, (int) round(($elapsedDays / $totalDays) * 100)));
        }

        return [
            'status' => $status,
            'label' => $label,
            'days_left' => $daysLeft,
            'is_expired' => $status === 'EXPIRED',
            'is_expiring_soon' => $status === 'EXPIRING_SOON',
            'expires_at' => $subscription['expires_at'],
            'next_payment_date' => $subscription['next_payment_date'] ?? $subscription['expires_at'],
            'countdown_target' => $subscription['expires_at'] . 'T23:59:59',
            'progress' => $progress,
        ];
    }
}

subscription_ensure_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       SUMMARY
    --------------------------------------------------------------------- */
    if ($action === 'summary') {
        $subscription = subscription_get_or_create_demo($pdo, $userId);
        $state = subscription_compute_state($subscription);

        json_out([
            'ok' => true,
            'subscription' => $subscription,
            'state' => $state,
        ]);
    }

    /* ---------------------------------------------------------------------
       DEMO STATE CONTROL
       Remove this section later when master admin billing is connected.
    --------------------------------------------------------------------- */
    if ($action === 'demo_set' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $mode = str_field($_POST, 'mode', 'active');

        $subscription = subscription_get_or_create_demo($pdo, $userId);

        if (empty($subscription)) {
            json_out(['ok' => false, 'error' => 'Could not load subscription.'], 422);
        }

        $today = date('Y-m-d');

        if ($mode === 'active') {
            $expiresAt = date('Y-m-d', strtotime('+60 days'));
            $nextPaymentDate = $expiresAt;
            $status = 'ACTIVE';
        } elseif ($mode === 'expiring') {
            $expiresAt = date('Y-m-d', strtotime('+3 days'));
            $nextPaymentDate = $expiresAt;
            $status = 'ACTIVE';
        } elseif ($mode === 'expired') {
            $expiresAt = date('Y-m-d', strtotime('-5 days'));
            $nextPaymentDate = $expiresAt;
            $status = 'EXPIRED';
        } elseif ($mode === 'renew') {
            $base = $subscription['expires_at'];

            if (!$base || strtotime($base) < strtotime($today)) {
                $base = $today;
            }

            $expiresAt = date('Y-m-d', strtotime($base . ' +30 days'));
            $nextPaymentDate = $expiresAt;
            $status = 'ACTIVE';
        } else {
            json_out(['ok' => false, 'error' => 'Unknown demo mode.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE subscriptions
                SET status = ?,
                    next_payment_date = ?,
                    expires_at = ?
                WHERE user_id = ?
            ");
            $stmt->execute([$status, $nextPaymentDate, $expiresAt, $userId]);

            $subscription = subscription_get_or_create_demo($pdo, $userId);
            $state = subscription_compute_state($subscription);

            json_out([
                'ok' => true,
                'message' => 'Demo subscription state updated.',
                'subscription' => $subscription,
                'state' => $state,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not update demo subscription.'], 422);
        }
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}

/* =========================================================================
   PAGE DATA
========================================================================= */

$subscription = subscription_get_or_create_demo($pdo, $userId);
$state = subscription_compute_state($subscription);

$planName = $subscription['plan_name'] ?? 'Pro Tier';
$price = (float) ($subscription['price'] ?? 250000);
$currency = $subscription['currency'] ?? 'UGX';
$billingCycle = $subscription['billing_cycle'] ?? 'School Term (3 Months)';
$startedAt = $subscription['started_at'] ?? date('Y-m-d');
$nextPaymentDate = $subscription['next_payment_date'] ?? date('Y-m-d');
$expiresAt = $subscription['expires_at'] ?? date('Y-m-d');

$status = $state['status'];
$statusLabel = $state['label'];
$daysLeft = $state['days_left'];

$statusBadgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
$statusIcon = 'ri-checkbox-circle-line';

if ($status === 'EXPIRING_SOON') {
    $statusBadgeClass = 'bg-amber-50 text-amber-700 border-amber-200';
    $statusIcon = 'ri-alarm-warning-line';
}

if ($status === 'EXPIRED') {
    $statusBadgeClass = 'bg-red-50 text-red-700 border-red-200';
    $statusIcon = 'ri-close-circle-line';
}

$daysLabel = $state['is_expired']
    ? 'Expired'
    : ($daysLeft === 0 ? 'Expires Today' : $daysLeft . ' Days Left');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Subscription & Billing</title>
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

        .subscription-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .subscription-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 18px -10px rgba(13, 148, 136, 0.18);
        }

        .countdown-box {
            min-width: 74px;
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            background: #f9fafb;
            padding: 0.75rem;
            text-align: center;
        }

        .countdown-value {
            font-size: 1.5rem;
            font-weight: 900;
            color: #111827;
        }

        .countdown-label {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            color: #9ca3af;
            margin-top: 2px;
        }

        .locked-module {
            opacity: 0.55;
            pointer-events: none;
            filter: grayscale(0.4);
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
                    <span class="text-primary opacity-100">Subscription</span> & Billing
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage your School Loft plan, renewal date, countdown, and access status</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start xl:self-auto">
                <div class="bg-teal-50 border border-teal-200 rounded-lg px-3 py-1.5 text-right hidden sm:block">
                    <div class="text-[10px] font-bold uppercase text-primary tracking-wider">Plan Status</div>
                    <div class="text-xs font-black text-gray-800"><?= e($statusLabel) ?></div>
                </div>

                <button onclick="setDemoState('renew', this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-vip-crown-line text-lg"></i> Renew Subscription
                </button>
            </div>
        </div>

        <!-- Status Alert -->
        <?php if ($status === 'EXPIRED'): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-300 text-red-800 rounded-xl text-sm font-semibold flex items-start gap-3 animate-fade-in-up">
                <i class="ri-close-circle-line text-xl mt-0.5"></i>
                <div>
                    <div class="font-black">Your subscription has expired.</div>
                    <div class="text-red-700 mt-1">
                        All School Loft modules are currently locked. Renew your subscription or contact School Loft Master Admin to restore access.
                    </div>
                </div>
            </div>
        <?php elseif ($status === 'EXPIRING_SOON'): ?>
            <div class="mb-6 p-4 bg-amber-50 border border-amber-300 text-amber-800 rounded-xl text-sm font-semibold flex items-start gap-3 animate-fade-in-up">
                <i class="ri-alarm-warning-line text-xl mt-0.5"></i>
                <div>
                    <div class="font-black">Your subscription is expiring soon.</div>
                    <div class="text-amber-700 mt-1">
                        Please renew before <?= e(date('d M Y', strtotime($expiresAt))) ?> to avoid interruption.
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="mb-6 p-4 bg-emerald-50 border border-emerald-300 text-emerald-800 rounded-xl text-sm font-semibold flex items-start gap-3 animate-fade-in-up">
                <i class="ri-checkbox-circle-line text-xl mt-0.5"></i>
                <div>
                    <div class="font-black">Your subscription is active.</div>
                    <div class="text-emerald-700 mt-1">
                        Valid until <?= e(date('d M Y', strtotime($expiresAt))) ?>.
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Quick Metrics -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="subscription-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Current Plan</div>
                <div class="text-2xl font-black text-gray-800 mt-0.5"><?= e($planName) ?></div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5"><?= e($billingCycle) ?></div>
            </div>

            <div class="subscription-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Plan Price</div>
                <div class="text-2xl font-black text-primary mt-0.5"><?= e(format_money($currency, $price)) ?></div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">Per <?= e(strtolower($billingCycle)) ?></div>
            </div>

            <div class="subscription-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Next Payment Date</div>
                <div class="text-2xl font-black text-gray-800 mt-0.5"><?= e(date('d M Y', strtotime($nextPaymentDate))) ?></div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">Renewal / payment due</div>
            </div>

            <div class="subscription-card bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-bold uppercase text-gray-400">Access Status</div>
                <div class="text-2xl font-black mt-0.5 <?= $status === 'EXPIRED' ? 'text-red-600' : ($status === 'EXPIRING_SOON' ? 'text-amber-600' : 'text-emerald-600') ?>">
                    <?= e($daysLabel) ?>
                </div>
                <div class="text-[10px] text-gray-500 font-medium mt-0.5">Expires <?= e(date('d M Y', strtotime($expiresAt))) ?></div>
            </div>
        </div>

        <!-- Main Subscription Card -->
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
            <!-- Plan Details -->
            <div class="xl:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-6 animate-fade-in-up">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                    <div>
                        <h3 class="font-black text-gray-900 text-lg flex items-center gap-2">
                            <i class="ri-vip-crown-line text-primary"></i> <?= e($planName) ?> Subscription
                        </h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Started on <?= e(date('d M Y', strtotime($startedAt))) ?> • Expires on <?= e(date('d M Y', strtotime($expiresAt))) ?>
                        </p>
                    </div>

                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border text-xs font-black uppercase <?= $statusBadgeClass ?>">
                        <i class="<?= $statusIcon ?>"></i> <?= e($statusLabel) ?>
                    </span>
                </div>

                <div class="mb-6">
                    <div class="flex items-center justify-between text-xs font-bold text-gray-500 mb-1">
                        <span>Subscription Period Progress</span>
                        <span><?= (int) $state['progress'] ?>%</span>
                    </div>
                    <div class="h-3 bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-3 rounded-full <?= $status === 'EXPIRED' ? 'bg-red-500' : ($status === 'EXPIRING_SOON' ? 'bg-amber-500' : 'bg-primary') ?>" style="width: <?= (int) $state['progress'] ?>%"></div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
                        <div class="text-xs font-black uppercase text-gray-400 mb-3">Included Features</div>
                        <ul class="space-y-2 text-sm text-gray-700">
                            <li class="flex items-center gap-2"><i class="ri-checkbox-circle-line text-emerald-500"></i> Student Management</li>
                            <li class="flex items-center gap-2"><i class="ri-checkbox-circle-line text-emerald-500"></i> Academics, Marks & Report Cards</li>
                            <li class="flex items-center gap-2"><i class="ri-checkbox-circle-line text-emerald-500"></i> Timetables & Exam Schedules</li>
                            <li class="flex items-center gap-2"><i class="ri-checkbox-circle-line text-emerald-500"></i> SMS & Broadcast Messaging</li>
                            <li class="flex items-center gap-2"><i class="ri-checkbox-circle-line text-emerald-500"></i> Employee Management</li>
                            <li class="flex items-center gap-2"><i class="ri-checkbox-circle-line text-emerald-500"></i> Accounting & School Fees</li>
                        </ul>
                    </div>

                    <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
                        <div class="text-xs font-black uppercase text-gray-400 mb-3">Billing Summary</div>

                        <div class="space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Plan</span>
                                <span class="font-bold text-gray-800"><?= e($planName) ?></span>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Billing Cycle</span>
                                <span class="font-bold text-gray-800"><?= e($billingCycle) ?></span>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Amount Due</span>
                                <span class="font-black text-primary"><?= e(format_money($currency, $price)) ?></span>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Next Payment</span>
                                <span class="font-bold text-gray-800"><?= e(date('d M Y', strtotime($nextPaymentDate))) ?></span>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <span class="text-gray-500">Access Expires</span>
                                <span class="font-bold text-gray-800"><?= e(date('d M Y', strtotime($expiresAt))) ?></span>
                            </div>
                        </div>

                        <div class="mt-4 p-3 bg-teal-50 border border-teal-200 rounded-lg text-xs text-teal-900 font-semibold">
                            Payment control will be managed by the School Loft Master Admin. This page currently runs on demo subscription data.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Countdown -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 animate-fade-in-up">
                <div class="text-xs font-black uppercase text-gray-400 mb-4 flex items-center gap-2">
                    <i class="ri-timer-line text-primary"></i> Countdown to Expiry
                </div>

                <div id="countdown-active" class="grid grid-cols-2 gap-3">
                    <div class="countdown-box">
                        <div class="countdown-value" id="cd-days">0</div>
                        <div class="countdown-label">Days</div>
                    </div>

                    <div class="countdown-box">
                        <div class="countdown-value" id="cd-hours">0</div>
                        <div class="countdown-label">Hours</div>
                    </div>

                    <div class="countdown-box">
                        <div class="countdown-value" id="cd-minutes">0</div>
                        <div class="countdown-label">Minutes</div>
                    </div>

                    <div class="countdown-box">
                        <div class="countdown-value" id="cd-seconds">0</div>
                        <div class="countdown-label">Seconds</div>
                    </div>
                </div>

                <div id="countdown-expired" class="hidden mt-4 p-4 bg-red-50 border border-red-200 rounded-xl text-sm font-bold text-red-700">
                    Subscription expired <span id="expired-days-label"></span>. Renew to unlock School Loft.
                </div>

                <div class="mt-5 p-4 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-600">
                    <div class="font-black uppercase text-gray-400 mb-2">Expiry Target</div>
                    <div class="font-bold text-gray-800"><?= e(date('d M Y', strtotime($expiresAt))) ?> at 11:59 PM</div>
                </div>

                <button onclick="setDemoState('renew', this)" class="mt-5 w-full bg-primary hover:bg-primary-dark text-white px-4 py-3 rounded-xl text-sm font-black transition-colors flex items-center justify-center gap-2">
                    <i class="ri-refresh-line"></i> Renew +30 Days
                </button>
            </div>
        </div>

        <!-- Demo Controls -->
        <div class="bg-white rounded-xl border border-dashed border-gray-300 shadow-sm p-6 mb-6 animate-fade-in-up" id="demo-controls" data-allow-expired>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="font-black text-gray-900 text-base flex items-center gap-2">
                        <i class="ri-flask-line text-primary"></i> Demo Subscription Controls
                    </h3>
                    <p class="text-xs text-gray-500 mt-1">
                        Temporary controls for testing. These will later be controlled from the School Loft Master Admin dashboard.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <button onclick="setDemoState('active', this)" class="px-4 py-3 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 text-sm font-black hover:bg-emerald-100 transition-colors">
                    Set Active
                </button>

                <button onclick="setDemoState('expiring', this)" class="px-4 py-3 rounded-xl border border-amber-200 bg-amber-50 text-amber-700 text-sm font-black hover:bg-amber-100 transition-colors">
                    Set Expiring Soon
                </button>

                <button onclick="setDemoState('expired', this)" class="px-4 py-3 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-black hover:bg-red-100 transition-colors">
                    Set Expired
                </button>

                <button onclick="setDemoState('renew', this)" class="px-4 py-3 rounded-xl border border-teal-200 bg-teal-50 text-teal-700 text-sm font-black hover:bg-teal-100 transition-colors">
                    Extend +30 Days
                </button>
            </div>
        </div>

        <!-- Locked Modules Preview -->
        <div class="animate-fade-in-up">
            <h3 class="text-xs font-bold uppercase text-gray-400 tracking-wider mb-4 flex items-center gap-2">
                <i class="ri-apps-2-line text-primary"></i> Protected Modules
            </h3>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 gap-4 <?= $status === 'EXPIRED' ? 'locked-module' : '' ?>">
                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary flex items-center justify-center text-2xl mb-2"><i class="ri-graduation-cap-line"></i></div>
                    <div class="text-sm font-bold text-gray-800">Academics</div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary flex items-center justify-center text-2xl mb-2"><i class="ri-user-6-line"></i></div>
                    <div class="text-sm font-bold text-gray-800">Students</div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary flex items-center justify-center text-2xl mb-2"><i class="ri-user-line"></i></div>
                    <div class="text-sm font-bold text-gray-800">Employees</div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary flex items-center justify-center text-2xl mb-2"><i class="ri-calculator-line"></i></div>
                    <div class="text-sm font-bold text-gray-800">Accounting</div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary flex items-center justify-center text-2xl mb-2"><i class="ri-broadcast-line"></i></div>
                    <div class="text-sm font-bold text-gray-800">Broadcast</div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col items-center text-center">
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary flex items-center justify-center text-2xl mb-2"><i class="ri-calendar-todo-line"></i></div>
                    <div class="text-sm font-bold text-gray-800">Timetables</div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
        const SUBSCRIPTION_STATUS = <?php echo json_encode($status); ?>;
        const COUNTDOWN_TARGET = <?php echo json_encode($state['countdown_target']); ?>;

        /* ---------------------------------------------------------------
           Utilities
        --------------------------------------------------------------- */

        function toast(message, isError = false) {
            const region = document.getElementById('toast-region');
            const el = document.createElement('div');
            el.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
            el.textContent = message;
            region.appendChild(el);
            setTimeout(() => el.remove(), 3500);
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
           Countdown
        --------------------------------------------------------------- */

        function updateCountdown() {
            const target = new Date(COUNTDOWN_TARGET);
            const now = new Date();
            const diff = target.getTime() - now.getTime();

            const daysEl = document.getElementById('cd-days');
            const hoursEl = document.getElementById('cd-hours');
            const minutesEl = document.getElementById('cd-minutes');
            const secondsEl = document.getElementById('cd-seconds');
            const expiredBox = document.getElementById('countdown-expired');
            const expiredDaysLabel = document.getElementById('expired-days-label');

            if (diff <= 0) {
                daysEl.textContent = '0';
                hoursEl.textContent = '0';
                minutesEl.textContent = '0';
                secondsEl.textContent = '0';

                const overdueDays = Math.floor(Math.abs(diff) / (1000 * 60 * 60 * 24));
                expiredBox.classList.remove('hidden');
                expiredDaysLabel.textContent = overdueDays <= 1 ? 'today' : `${overdueDays} day(s) ago`;

                return;
            }

            expiredBox.classList.add('hidden');

            const days = Math.floor(diff / (1000 * 60 * 60 * 24));
            const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((diff % (1000 * 60)) / 1000);

            daysEl.textContent = String(days);
            hoursEl.textContent = String(hours).padStart(2, '0');
            minutesEl.textContent = String(minutes).padStart(2, '0');
            secondsEl.textContent = String(seconds).padStart(2, '0');
        }

        setInterval(updateCountdown, 1000);
        updateCountdown();

        /* ---------------------------------------------------------------
           Expired link protection on this page
        --------------------------------------------------------------- */

        function lockExpiredNavigation() {
            document.addEventListener('click', function (e) {
                const anchor = e.target.closest('a');

                if (!anchor) return;

                if (anchor.hasAttribute('data-allow-expired')) return;

                const href = anchor.getAttribute('href') || '';

                if (href.startsWith('#')) return;
                if (href.includes('logout.php')) return;
                if (href.includes('subscription.php')) return;

                e.preventDefault();
                toast('Subscription expired. Renew to unlock School Loft.', true);
            }, true);
        }

        if (SUBSCRIPTION_STATUS === 'EXPIRED') {
            lockExpiredNavigation();
        }

        /* ---------------------------------------------------------------
           Demo controls
        --------------------------------------------------------------- */

        async function setDemoState(mode, btn) {
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = 'Updating...';

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('mode', mode);

            const data = await api('demo_set', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                toast(data.error || 'Could not update demo subscription.', true);
                return;
            }

            toast(data.message || 'Demo subscription updated.');
            window.location.reload();
        }
    </script>
</body>
</html>