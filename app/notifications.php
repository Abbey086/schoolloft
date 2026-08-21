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

function ensure_notification_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notifications (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                category VARCHAR(30) NOT NULL DEFAULT 'SYSTEM',
                level VARCHAR(20) NOT NULL DEFAULT 'INFO',
                sender_name VARCHAR(120) NOT NULL DEFAULT 'School Loft System Admin',
                title VARCHAR(180) NOT NULL,
                body TEXT NULL,
                action_label VARCHAR(120) NULL,
                action_url VARCHAR(255) NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                seen_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_notifications_user_unread (user_id, is_read),
                KEY idx_notifications_user_created (user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notification_seeds (
                user_id INT UNSIGNED NOT NULL,
                seeded_at DATETIME NOT NULL,
                PRIMARY KEY (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if tables already exist.
    }
}

function notification_created_date(string $offset): string
{
    return date('Y-m-d H:i:s', strtotime($offset));
}



function unread_count(PDO $pdo, int $userId): int
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/* =========================================================================
   BOOTSTRAP / ROUTER
========================================================================= */

ensure_notification_tables($pdo);

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST NOTIFICATIONS
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        
        $notifications = [];

        try {
            $stmt = $pdo->prepare("
                SELECT
                    id,
                    category,
                    level,
                    sender_name,
                    title,
                    body,
                    action_label,
                    action_url,
                    is_read,
                    seen_at,
                    created_at
                FROM notifications
                WHERE user_id = ?
                ORDER BY is_read ASC, created_at DESC
            ");
            $stmt->execute([$userId]);
            $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $notifications = [];
        }

        json_out([
            'ok' => true,
            'notifications' => $notifications,
            'unread_count' => unread_count($pdo, $userId),
        ]);
    }

    /* ---------------------------------------------------------------------
       UNREAD COUNT ONLY
    --------------------------------------------------------------------- */
    if ($action === 'count') {
        json_out([
            'ok' => true,
            'unread_count' => unread_count($pdo, $userId),
        ]);
    }

    /* ---------------------------------------------------------------------
       MARK ONE AS READ
    --------------------------------------------------------------------- */
    if ($action === 'read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid notification.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1, seen_at = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([date('Y-m-d H:i:s'), $id, $userId]);

            json_out([
                'ok' => true,
                'unread_count' => unread_count($pdo, $userId),
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not mark notification as read.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       MARK ONE AS UNREAD
    --------------------------------------------------------------------- */
    if ($action === 'unread' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid notification.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 0, seen_at = NULL
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);

            json_out([
                'ok' => true,
                'unread_count' => unread_count($pdo, $userId),
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not mark notification as unread.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       MARK ALL AS READ
    --------------------------------------------------------------------- */
    if ($action === 'read_all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        try {
            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1, seen_at = ?
                WHERE user_id = ? AND is_read = 0
            ");
            $stmt->execute([date('Y-m-d H:i:s'), $userId]);

            json_out([
                'ok' => true,
                'unread_count' => unread_count($pdo, $userId),
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not mark all notifications as read.'], 422);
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
    <title>School Loft - Notifications</title>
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

        .notification-card {
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }

        .notification-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 18px -10px rgba(13, 148, 136, 0.18);
        }

        .filter-btn {
            padding: 0.45rem 0.9rem;
            border-radius: 0.5rem;
            font-size: 0.8rem; 
            border: 1px solid #e5e7eb;
            background: white;
            color: #4b5563;
            transition: all 0.2s ease;
        }

        .filter-btn:hover {
            background: #f9fafb;
        }

        .filter-btn-active {
            background: #0d9488;
            border-color: #0d9488;
            color: white;
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <div id="toast-region"></div>

    <main class="pt-20 px-4 max-w-5xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-6 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Notifications</span>
                </h2>
                <p class="text-sm text-gray-500 mt-1">System announcements, alerts and action items sent to your school</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start xl:self-auto">
              

                <button onclick="markAllRead(this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm transition-colors flex items-center gap-1.5">
                    <i class="ri-checkbox-circle-line text-lg"></i> Mark All Read
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-semibold uppercase text-gray-400">Unread</div>
                <div class="text-2xl font-semibold text-red-600 mt-0.5" id="stat-unread">0</div>
            </div>

            <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-semibold uppercase text-gray-400">Total Notifications</div>
                <div class="text-2xl font-semibold text-gray-800 mt-0.5" id="stat-total">0</div>
            </div>

            <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-semibold uppercase text-gray-400">Read / Seen</div>
                <div class="text-2xl font-semibold text-emerald-600 mt-0.5" id="stat-read">0</div>
            </div>

            <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
                <div class="text-[11px] font-semibold uppercase text-gray-400">With Action Link</div>
                <div class="text-2xl font-semibold text-primary mt-0.5" id="stat-action">0</div>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm mb-6 animate-fade-in-up">
            <div class="flex flex-col md:flex-row gap-3 md:items-center justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <button class="filter-btn filter-btn-active" data-filter="ALL">All</button>
                    <button class="filter-btn" data-filter="UNREAD">Unread</button>
                    <button class="filter-btn" data-filter="READ">Read</button>
                </div>

                <div class="w-full md:w-80 relative">
                    <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                    <input
                        type="text"
                        id="search-input"
                        placeholder="Search notifications..."
                        class="w-full pl-9 pr-4 py-2 border rounded-lg text-sm bg-gray-50 focus:outline-none focus:border-primary"
                    >
                </div>
            </div>
        </div>

        <!-- Notifications List -->
        <div id="notifications-list" class="space-y-4 animate-fade-in-up">
            <div class="bg-white border border-dashed border-gray-300 rounded-xl p-10 text-center text-gray-400 text-sm">
                Loading notifications&hellip;
            </div>
        </div>
    </main>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let notifications = [];
        let unreadCount = 0;
        let currentFilter = 'ALL';
        let currentSearch = '';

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

        function timeAgo(datetime) {
            if (!datetime) return '';

            const d = new Date(String(datetime).replace(' ', 'T'));
            if (isNaN(d.getTime())) return datetime;

            const seconds = Math.floor((Date.now() - d.getTime()) / 1000);

            if (seconds < 60) return 'Just now';

            const minutes = Math.floor(seconds / 60);
            if (minutes < 60) return `${minutes} min${minutes === 1 ? '' : 's'} ago`;

            const hours = Math.floor(minutes / 60);
            if (hours < 24) return `${hours} hour${hours === 1 ? '' : 's'} ago`;

            const days = Math.floor(hours / 24);
            if (days < 7) return `${days} day${days === 1 ? '' : 's'} ago`;

            return d.toLocaleDateString('en-GB', {
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            });
        }

        function categoryBadge(category) {
            const map = {
                SYSTEM: 'bg-gray-100 text-gray-700 border-gray-200',
                ACADEMICS: 'bg-teal-50 text-teal-700 border-teal-200',
                BILLING: 'bg-amber-50 text-amber-700 border-amber-200',
                UPDATE: 'bg-blue-50 text-blue-700 border-blue-200',
                MAINTENANCE: 'bg-purple-50 text-purple-700 border-purple-200',
                SECURITY: 'bg-red-50 text-red-700 border-red-200'
            };

            const cls = map[category] || map.SYSTEM;

            return `<span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[10px] font-semibold uppercase ${cls}">${escapeHtml(category)}</span>`;
        }

        function levelIcon(level) {
            const map = {
                INFO: {
                    icon: 'ri-information-line',
                    cls: 'bg-blue-50 text-blue-600 border-blue-200'
                },
                SUCCESS: {
                    icon: 'ri-checkbox-circle-line',
                    cls: 'bg-emerald-50 text-emerald-600 border-emerald-200'
                },
                WARNING: {
                    icon: 'ri-alert-line',
                    cls: 'bg-amber-50 text-amber-600 border-amber-200'
                },
                CRITICAL: {
                    icon: 'ri-alarm-warning-line',
                    cls: 'bg-red-50 text-red-600 border-red-200'
                }
            };

            const item = map[level] || map.INFO;

            return `
                <div class="w-11 h-11 rounded-xl border ${item.cls} flex items-center justify-center text-xl shrink-0">
                    <i class="${item.icon}"></i>
                </div>
            `;
        }

        function updateDocumentTitle() {
            document.title = unreadCount > 0
                ? `(${unreadCount}) School Loft - Notifications`
                : 'School Loft - Notifications';
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load notifications.', true);
                return;
            }

            notifications = data.notifications || [];
            unreadCount = Number(data.unread_count || 0);

            renderStats();
            renderList();
            updateDocumentTitle();
        }

        function renderStats() {
            const total = notifications.length;
            const read = notifications.filter(n => Number(n.is_read) === 1).length;
            const action = notifications.filter(n => n.action_url && String(n.action_url).trim() !== '').length;

            document.getElementById('stat-unread').textContent = unreadCount;
            document.getElementById('stat-total').textContent = total;
            document.getElementById('stat-read').textContent = read;
            document.getElementById('stat-action').textContent = action;
        }

        function filteredNotifications() {
            let list = notifications.slice();

            if (currentFilter === 'UNREAD') {
                list = list.filter(n => Number(n.is_read) === 0);
            }

            if (currentFilter === 'READ') {
                list = list.filter(n => Number(n.is_read) === 1);
            }

            const term = currentSearch.trim().toLowerCase();

            if (term) {
                list = list.filter(n => {
                    const haystack = [
                        n.title,
                        n.body,
                        n.sender_name,
                        n.category,
                        n.level,
                        n.action_label
                    ].filter(Boolean).join(' ').toLowerCase();

                    return haystack.includes(term);
                });
            }

            return list;
        }

        function renderList() {
            const container = document.getElementById('notifications-list');
            const list = filteredNotifications();

            if (!list.length) {
                container.innerHTML = `
                    <div class="bg-white border border-dashed border-gray-300 rounded-xl p-10 text-center text-gray-400 text-sm">
                        No notifications found.
                    </div>
                `;
                return;
            }

            container.innerHTML = list.map(n => {
                const unread = Number(n.is_read) === 0;
                const hasAction = n.action_url && String(n.action_url).trim() !== '';

                return `
                    <div class="notification-card bg-white border rounded-xl p-4 ${unread ? 'border-primary/40 bg-teal-50/20' : 'border-gray-200'}">
                        <div class="flex gap-3">
                            ${levelIcon(n.level)}

                            <div class="flex-1 min-w-0">
                                <div class="flex flex-col md:flex-row md:items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2 mb-1">
                                            ${categoryBadge(n.category)}
                                            ${unread ? '<span class="inline-flex items-center px-2.5 py-1 rounded-full bg-primary text-white text-[10px] font-semibold uppercase">Unread</span>' : ''}
                                        </div>

                                        <h3 class="font-semibold text-gray-900 text-base leading-snug">
                                            ${escapeHtml(n.title)}
                                        </h3>

                                        <p class="text-xs text-gray-500 font-semibold mt-0.5">
                                            From ${escapeHtml(n.sender_name || 'School Loft System Admin')}
                                            • ${escapeHtml(timeAgo(n.created_at))}
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        ${unread ? `
                                            <button data-mark-read="${n.id}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors">
                                                Mark Read
                                            </button>
                                        ` : `
                                            <button data-mark-unread="${n.id}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors">
                                                Mark Unread
                                            </button>
                                        `}

                                    </div>
                                </div>

                                ${n.body ? `<p class="text-sm text-gray-600 mt-2 leading-relaxed">${escapeHtml(n.body)}</p>` : ''}

                                <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                                    <div>
                                        ${hasAction ? `
                                            <button
                                                data-open-action="${n.id}"
                                                data-action-url="${escapeHtml(n.action_url)}"
                                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-primary hover:bg-primary-dark text-white text-xs transition-colors"
                                            >
                                                <i class="ri-links-line"></i> ${escapeHtml(n.action_label || 'Open')}
                                            </button>
                                        ` : ''}
                                    </div>

                                    <div class="text-[11px] font-semibold text-gray-400">
                                        ${Number(n.is_read) === 1 && n.seen_at ? `Seen ${escapeHtml(timeAgo(n.seen_at))}` : `Received ${escapeHtml(timeAgo(n.created_at))}`}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Actions
        --------------------------------------------------------------- */

        function makeFormDataWithId(id) {
            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('id', id);
            return fd;
        }

        async function markRead(id, refresh = true) {
            const data = await api('read', { body: makeFormDataWithId(id) });

            if (!data.ok) {
                toast(data.error || 'Could not mark notification as read.', true);
                return data;
            }

            unreadCount = Number(data.unread_count || 0);

            if (refresh) {
                await loadData();
            }

            return data;
        }

        async function markUnread(id) {
            const data = await api('unread', { body: makeFormDataWithId(id) });

            if (!data.ok) {
                toast(data.error || 'Could not mark notification as unread.', true);
                return;
            }

            unreadCount = Number(data.unread_count || 0);
            await loadData();
        }

        

        async function markAllRead(btn) {
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = 'Marking...';

            const data = await api('read_all', { body: (() => {
                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                return fd;
            })() });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                toast(data.error || 'Could not mark all notifications as read.', true);
                return;
            }

            unreadCount = Number(data.unread_count || 0);
            toast('All notifications marked as read.');
            await loadData();
        }

         

        async function openAction(id, url) {
            await markRead(id, false);

            if (!url || url === '#') {
                await loadData();
                return;
            }

            if (String(url).startsWith('http')) {
                window.open(url, '_blank');
            } else {
                window.location.href = url;
            }
        }

        /* ---------------------------------------------------------------
           Event delegation
        --------------------------------------------------------------- */

        document.getElementById('notifications-list').addEventListener('click', async (e) => {
            const readBtn = e.target.closest('[data-mark-read]');
            if (readBtn) {
                await markRead(Number(readBtn.dataset.markRead));
                return;
            }

            const unreadBtn = e.target.closest('[data-mark-unread]');
            if (unreadBtn) {
                await markUnread(Number(unreadBtn.dataset.markUnread));
                return;
            }

       

            const actionBtn = e.target.closest('[data-open-action]');
            if (actionBtn) {
                await openAction(Number(actionBtn.dataset.openAction), actionBtn.dataset.actionUrl);
                return;
            }
        });

        /* ---------------------------------------------------------------
           Filters / search
        --------------------------------------------------------------- */

        document.querySelectorAll('[data-filter]').forEach(btn => {
            btn.addEventListener('click', () => {
                currentFilter = btn.dataset.filter;

                document.querySelectorAll('[data-filter]').forEach(b => b.classList.remove('filter-btn-active'));
                btn.classList.add('filter-btn-active');

                renderList();
            });
        });

        document.getElementById('search-input').addEventListener('input', function () {
            currentSearch = this.value;
            renderList();
        });

        /* ---------------------------------------------------------------
           Init
        --------------------------------------------------------------- */

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>