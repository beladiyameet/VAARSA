<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';

app_session_start();

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
    redirect(customerLoginUrl('my_orders.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$csrfToken = $_POST['csrf_token'] ?? null;
if (!isValidSessionCsrfToken($csrfToken)) {
    http_response_code(403);
    exit('Your session expired. Refresh the page and try again.');
}

$orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
if ($orderId === false || $orderId === null || $orderId < 1) {
    http_response_code(400);
    exit('Invalid order request.');
}

$userId = $_SESSION['user_id'];
$conn->begin_transaction();
try {
    $orderStatement = $conn->prepare('SELECT id FROM orders WHERE id = ? AND user_id = ? AND customer_deleted_at IS NULL FOR UPDATE');
    $orderStatement->bind_param('ii', $orderId, $userId);
    $orderStatement->execute();
    $orderExists = $orderStatement->get_result()->num_rows === 1;
    $orderStatement->close();

    if (!$orderExists) {
        $conn->rollback();
        redirect('my_orders.php?msg=not_found');
    }

    $removeStatement = $conn->prepare('UPDATE orders SET customer_deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ? AND customer_deleted_at IS NULL');
    $removeStatement->bind_param('ii', $orderId, $userId);
    $removeStatement->execute();
    $removedFromHistory = $removeStatement->affected_rows === 1;
    $removeStatement->close();

    if (!$removedFromHistory) {
        throw new RuntimeException('The selected order was not removed from customer history.');
    }

    $conn->commit();
    redirect('my_orders.php?msg=deleted');
} catch (Throwable $error) {
    $conn->rollback();
    error_log('Customer order-history removal failed: ' . $error->getMessage());
    redirect('my_orders.php?msg=delete_failed');
}
