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

$statusLogs = [];
$inventoryLogs = [];

try {
    $statusLogs = $pdo->query("
        SELECT l.id, l.order_id, l.from_status, l.to_status, l.note, l.created_at,
               COALESCE(u.NAME, 'System') AS actor_name
        FROM order_status_logs l
        LEFT JOIN users u ON u.user_id = l.changed_by
        ORDER BY l.created_at DESC
        LIMIT 50
    ")->fetchAll(PDO::FETCH_ASSOC);

    $inventoryLogs = $pdo->query("
        SELECT i.log_id, i.product_id, i.change_qty, i.reason, i.created_at,
               COALESCE(p.NAME, CONCAT('Product #', i.product_id)) AS product_name
        FROM inventory_logs i
        LEFT JOIN products p ON p.product_id = i.product_id
        ORDER BY i.created_at DESC
        LIMIT 50
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[admin/logs.php] ' . $e->getMessage());
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Activity Logs | MyBrand Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 min-h-screen">
    <?php require_once __DIR__ . '/include/navbar.php'; ?>

    <main class="md:ml-64 p-4 sm:p-6 lg:p-8">
        <div class="max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Activity Logs</h1>
                <p class="text-sm text-gray-500 mt-1">Recent order status transitions and stock inventory movements.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Order Status Logs -->
                <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200">
                        <h2 class="text-base font-semibold text-gray-900">Order Status History</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm divide-y divide-gray-100">
                            <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                                <tr>
                                    <th class="px-4 py-3 text-left">Order</th>
                                    <th class="px-4 py-3 text-left">Transition</th>
                                    <th class="px-4 py-3 text-left">By</th>
                                    <th class="px-4 py-3 text-left">Time</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php if (!$statusLogs): ?>
                                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No order status logs yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($statusLogs as $log): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3 font-medium text-indigo-600">#<?= (int)$log['order_id'] ?></td>
                                            <td class="px-4 py-3">
                                                <span class="capitalize text-gray-500"><?= htmlspecialchars((string)$log['from_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <span class="mx-1 text-gray-400">&rarr;</span>
                                                <span class="capitalize font-semibold text-gray-900"><?= htmlspecialchars((string)$log['to_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <?php if (!empty($log['note'])): ?>
                                                    <p class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars((string)$log['note'], ENT_QUOTES, 'UTF-8') ?></p>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-gray-700"><?= htmlspecialchars((string)$log['actor_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap"><?= htmlspecialchars(date('d M H:i', strtotime((string)$log['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Inventory Logs -->
                <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200">
                        <h2 class="text-base font-semibold text-gray-900">Inventory Movements</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm divide-y divide-gray-100">
                            <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                                <tr>
                                    <th class="px-4 py-3 text-left">Product</th>
                                    <th class="px-4 py-3 text-left">Change</th>
                                    <th class="px-4 py-3 text-left">Reason</th>
                                    <th class="px-4 py-3 text-left">Time</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php if (!$inventoryLogs): ?>
                                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No inventory logs yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($inventoryLogs as $inv): ?>
                                        <?php $qty = (int)$inv['change_qty']; ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3 font-medium text-gray-900"><?= htmlspecialchars((string)$inv['product_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="px-4 py-3 font-semibold <?= $qty >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                                                <?= $qty >= 0 ? '+' . $qty : (string)$qty ?>
                                            </td>
                                            <td class="px-4 py-3 text-gray-600"><?= htmlspecialchars((string)($inv['reason'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap"><?= htmlspecialchars(date('d M H:i', strtotime((string)$inv['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </main>
</body>
</html>
