<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = strtolower((string)($_SESSION['role'] ?? ''));
if (!empty($_SESSION['user_id']) && $role === 'admin') {
    header('Location: /MyBrand_Ecommerce/admin/controller/dashboard/dashboard.php');
    exit;
}
if (!empty($_SESSION['user_id']) && $role === 'staff') {
    header('Location: /MyBrand_Ecommerce/pos/staff_dashboard.php');
    exit;
}

header('Location: /MyBrand_Ecommerce/auth/Log/login.php');
exit;
