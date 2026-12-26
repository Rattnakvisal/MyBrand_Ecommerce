<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/conn.php';

$pdo = $pdo ?? ($conn ?? null);
if (!$pdo instanceof PDO) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection missing']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid order id']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Lock row so concurrent cancellations cannot double-restock
    $stmt = $pdo->prepare('SELECT order_status, payment_status FROM orders WHERE order_id = :oid AND user_id = :uid LIMIT 1 FOR UPDATE');
    $stmt->execute([':oid' => $orderId, ':uid' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Order not found']);
        exit;
    }

    $current = strtolower(trim((string)($row['order_status'] ?? '')));
    $payment = strtolower(trim((string)($row['payment_status'] ?? 'unpaid')));

    // Disallow cancelling if already shipped/completed/delivered/cancelled
    if (in_array($current, ['shipped', 'completed', 'delivered', 'cancelled'], true)) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Order cannot be cancelled']);
        exit;
    }

    // Restock items back to inventory
    $itStmt = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = :oid');
    $itStmt->execute([':oid' => $orderId]);
    $restockStmt = $pdo->prepare('UPDATE products SET stock = stock + :qty WHERE product_id = :pid');
    $invLogStmt  = $pdo->prepare("INSERT INTO inventory_logs (product_id, change_qty, reason) VALUES (:pid, :qty, 'customer_cancelled')");
    foreach ($itStmt->fetchAll(PDO::FETCH_ASSOC) as $it) {
        $qty = (int)$it['quantity'];
        $pid = (int)$it['product_id'];
        if ($qty > 0 && $pid > 0) {
            $restockStmt->execute([':qty' => $qty, ':pid' => $pid]);
            $invLogStmt->execute([':pid' => $pid, ':qty' => $qty]);
        }
    }

    // Mark order cancelled, record timestamp/reason, and zero out payment amount
    $newPayment = ($payment === 'paid' ? 'refunded' : $payment);
    $u = $pdo->prepare(
        "UPDATE orders
         SET order_status = 'cancelled',
             payment_status = :new_payment,
             cancelled_at = NOW(),
             cancelled_reason = 'Cancelled by customer',
             updated_at = NOW()
         WHERE order_id = :oid AND user_id = :uid"
    );
    $u->execute([':new_payment' => $newPayment, ':oid' => $orderId, ':uid' => $userId]);

    $pdo->prepare('UPDATE payments SET amount = 0 WHERE order_id = :oid')->execute([':oid' => $orderId]);

    try {
        $pdo->prepare("INSERT INTO order_status_logs (order_id, changed_by, from_status, to_status, note) VALUES (:oid, :uid, :from, 'cancelled', 'Cancelled by customer')")
            ->execute([':oid' => $orderId, ':uid' => $userId, ':from' => $current]);
    } catch (Throwable) { /* ignore optional log errors */ }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'order_id' => $orderId,
        'previous_payment_status' => $payment,
        'new_payment_status' => $newPayment,
    ]);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[cancel_order.php] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Internal error']);
    exit;
}
