<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/order_fulfillment.php';
require_once dirname(__DIR__) . '/store_notifications.php';
require_once dirname(__DIR__) . '/inventory.php';

app_session_start();

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id']) || $_SESSION['user_id'] < 1) {
    redirect(customerLoginUrl('my_orders.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!orderFulfillmentSchemaAvailable($conn)) {
    http_response_code(503);
    exit('Order fulfillment is not enabled on this database.');
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Your session expired. Refresh the page and try again.');
}

$orderLineId = filter_input(INPUT_POST, 'order_line_id', FILTER_VALIDATE_INT);
if ($orderLineId === false || $orderLineId === null || $orderLineId < 1) {
    http_response_code(400);
    exit('Invalid order request.');
}

$userId = $_SESSION['user_id'];
$transactionStarted = false;
$orderEmailKey = null;
try {
    $conn->begin_transaction();
    $transactionStarted = true;
    $group = lockOrderFulfillmentGroup($conn, $orderLineId, $userId);

    if ($group === null) {
        $conn->rollback();
        redirect('my_orders.php?msg=not_found');
    }

    $groupStatus = orderFulfillmentGroupStatus($group);
    if (!$groupStatus['consistent'] || $groupStatus['status'] !== 'pending') {
        $conn->rollback();
        redirect('my_orders.php?msg=cancel_not_allowed');
    }

    foreach ($group as $line) {
        if ($line['payment_status'] === 'completed') {
            $conn->rollback();
            redirect('my_orders.php?msg=cancel_payment_completed');
        }
    }

    if (!updateOrderFulfillmentGroup($conn, $group, 'cancelled')) {
        throw new RuntimeException('The complete order group was not cancelled.');
    }

    foreach ($group as $line) {
        $pId = (int) ($line['unified_product_id'] ?? $line['product_id']);
        $qty = (int) ($line['quantity'] ?? 0);
        if ($pId > 0 && $qty > 0) {
            inventoryRestoreStock($conn, $pId, $qty, (string) $orderId, "customer#{$userId}", "Customer cancellation of order #{$orderId}");
        }
    }

    $representative = $group[0];
    $notificationGroupId = (int) $representative['order_id'] > 0
        ? (int) $representative['order_id']
        : (int) $representative['id'];
    storeNotificationOrderStatus($conn, $userId, $notificationGroupId, 'cancelled');
    $orderEmailKey = storeNotificationQueueOrderEmailSafely(
        $conn,
        $userId,
        $notificationGroupId,
        'cancelled'
    );

    $conn->commit();
    $transactionStarted = false;
    if ($orderEmailKey !== null) {
        storeNotificationDeliverOrderEmail($conn, $orderEmailKey);
    }
    redirect('my_orders.php?msg=cancelled');
} catch (Throwable $error) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    error_log('Customer order cancellation failed: ' . $error->getMessage());
    redirect('my_orders.php?msg=cancel_failed');
}
