<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/conn.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo = $pdo ?? ($conn ?? null);
if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit('Database connection missing.');
}

$role = strtolower((string)($_SESSION['role'] ?? ''));
if (empty($_SESSION['user_id']) || !in_array($role, ['admin', 'staff'], true)) {
    header('Location: /MyBrand_Ecommerce/auth/Log/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $nid = (int)($_POST['id'] ?? 0);
    if ($act === 'mark_all_read') {
        $pdo->exec("UPDATE notifications SET is_read = 1 WHERE is_read = 0");
    } elseif ($act === 'mark_read' && $nid > 0) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ?")->execute([$nid]);
    } elseif ($act === 'delete' && $nid > 0) {
        $pdo->prepare("DELETE FROM notifications WHERE notification_id = ?")->execute([$nid]);
    }
    header('Location: /MyBrand_Ecommerce/admin/notifications.php');
    exit;
}

$items = $pdo->query("
    SELECT n.notification_id, n.title, n.message, n.TYPE AS type, n.is_read, n.created_at,
           u.NAME AS user_name
    FROM notifications n
    LEFT JOIN users u ON u.user_id = n.user_id
    ORDER BY n.created_at DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Notifications | MyBrand Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 min-h-screen">
    <?php require_once __DIR__ . '/include/navbar.php'; ?>

    <main class="md:ml-64 p-4 sm:p-6 lg:p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">All Notifications</h1>
                    <p class="text-sm text-gray-500 mt-1">Order, payment, inventory, and system alerts.</p>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="mark_all_read">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">
                        Mark All Read
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm divide-y divide-gray-100">
                <?php if (!$items): ?>
                    <div class="p-10 text-center text-gray-400">No notifications found.</div>
                <?php else: ?>
                    <?php foreach ($items as $n): ?>
                        <?php $isRead = (int)$n['is_read'] === 1; ?>
                        <div class="p-5 flex items-start justify-between gap-4 <?= $isRead ? '' : 'bg-indigo-50/50' ?>">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 uppercase">
                                        <?= htmlspecialchars((string)$n['type'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <h3 class="text-sm font-semibold text-gray-900"><?= htmlspecialchars((string)$n['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                                </div>
                                <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars((string)$n['message'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="text-xs text-gray-400 mt-1.5">
                                    Target: <?= htmlspecialchars((string)($n['user_name'] ?? 'All Admins'), ENT_QUOTES, 'UTF-8') ?>
                                    &bull; <?= htmlspecialchars(date('d M Y H:i', strtotime((string)$n['created_at'])), ENT_QUOTES, 'UTF-8') ?>
                                </p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <?php if (!$isRead): ?>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="id" value="<?= (int)$n['notification_id'] ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg border text-xs font-medium text-indigo-600 hover:bg-indigo-50">Read</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$n['notification_id'] ?>">
                                    <button type="submit" class="px-3 py-1.5 rounded-lg border text-xs font-medium text-rose-600 hover:bg-rose-50">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
