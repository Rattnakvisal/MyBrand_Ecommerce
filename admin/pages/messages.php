<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/conn.php';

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
    $mid = (int)($_POST['id'] ?? 0);
    if ($act === 'mark_all_read') {
        $pdo->exec("UPDATE contact_messages SET is_read = 1, read_at = NOW() WHERE is_read = 0");
    } elseif ($act === 'mark_read' && $mid > 0) {
        $pdo->prepare("UPDATE contact_messages SET is_read = 1, read_at = NOW() WHERE message_id = ?")->execute([$mid]);
    } elseif ($act === 'delete' && $mid > 0) {
        $pdo->prepare("DELETE FROM contact_messages WHERE message_id = ?")->execute([$mid]);
    }
    header('Location: /MyBrand_Ecommerce/admin/pages/messages.php');
    exit;
}

$messages = $pdo->query("
    SELECT message_id, NAME, email, message, is_read, created_at
    FROM contact_messages
    ORDER BY created_at DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Contact Messages | MyBrand Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 min-h-screen">
    <?php require_once __DIR__ . '/../include/navbar.php'; ?>

    <main class="md:ml-64 p-4 sm:p-6 lg:p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Contact Messages</h1>
                    <p class="text-sm text-gray-500 mt-1">Customer inquiries submitted from the storefront contact form.</p>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="mark_all_read">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">
                        Mark All Read
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm divide-y divide-gray-100">
                <?php if (!$messages): ?>
                    <div class="p-10 text-center text-gray-400">No contact messages yet.</div>
                <?php else: ?>
                    <?php foreach ($messages as $m): ?>
                        <?php $isRead = (int)$m['is_read'] === 1; ?>
                        <div class="p-5 flex items-start justify-between gap-4 <?= $isRead ? '' : 'bg-indigo-50/50' ?>">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-sm font-semibold text-gray-900"><?= htmlspecialchars((string)$m['NAME'], ENT_QUOTES, 'UTF-8') ?></h3>
                                    <span class="text-xs text-gray-500">&lt;<?= htmlspecialchars((string)$m['email'], ENT_QUOTES, 'UTF-8') ?>&gt;</span>
                                    <?php if (!$isRead): ?>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-700">Unread</span>
                                    <?php endif; ?>
                                </div>
                                <p class="text-sm text-gray-700 mt-2 whitespace-pre-line"><?= htmlspecialchars((string)$m['message'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="text-xs text-gray-400 mt-2"><?= htmlspecialchars(date('d M Y H:i', strtotime((string)$m['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <?php if (!$isRead): ?>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="id" value="<?= (int)$m['message_id'] ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg border text-xs font-medium text-indigo-600 hover:bg-indigo-50">Mark Read</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$m['message_id'] ?>">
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
