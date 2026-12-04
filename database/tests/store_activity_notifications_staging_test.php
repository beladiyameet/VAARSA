<?php

declare(strict_types=1);

if (!defined('APP_AUTH_TEST_MODE')) {
    define('APP_AUTH_TEST_MODE', true);
}
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/helpers.php';
require_once dirname(__DIR__, 2) . '/app/store_notifications.php';
require_once dirname(__DIR__, 2) . '/app/order_fulfillment.php';

if ($conn->query('SELECT DATABASE()')->fetch_row()[0] !== 'o_product_task4_restore_20261022') {
    throw new RuntimeException('Refusing to run: select the isolated notification staging database.');
}
if (
    !storeNotificationSchemaAvailable($conn) ||
    $conn->query("SHOW COLUMNS FROM store_activity_notifications LIKE 'deleted_at'")->num_rows !== 1 ||
    $conn->query("SHOW TABLES LIKE 'order_event_email_outbox'")->num_rows !== 1
) {
    throw new RuntimeException('Apply the Phase 3 notification migration to isolated staging before this test.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};
$count = static function (string $table) use ($conn): int {
    return (int) $conn->query('SELECT COUNT(*) FROM `' . $table . '`')->fetch_row()[0];
};

$baseline = [
    'users' => $count('users'),
    'admin' => $count('admin'),
    'store_activity_notifications' => $count('store_activity_notifications'),
    'order_event_email_outbox' => $count('order_event_email_outbox'),
];
$testUserIds = [];
$testAdminId = 0;
$orderIds = [];
$productId = random_int(900000000, 999999999);
$emailKeys = [];
$deliveryCalls = [];
$usernamePrefix = 'phase3-notification-' . bin2hex(random_bytes(6));
$adminEmail = $usernamePrefix . '@example.invalid';
$orderId = random_int(800000000, 899999999);
$orderIds[] = $orderId;
$failedEmailOrderId = random_int(700000000, 799999999);
$orderIds[] = $failedEmailOrderId;

putenv('APP_ENV=development');
putenv('APP_BASE_URL=http://localhost/Online%20product%20selling%20system');
$GLOBALS['app_auth_test_mail_transport'] = static function (
    string $recipient,
    string $subject,
    string $body
) use (&$deliveryCalls): bool {
    $deliveryCalls[] = [$recipient, $subject, $body];
    return count($deliveryCalls) !== 5;
};

try {
    $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $insertUser = $conn->prepare(
        'INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 1)'
    );
    foreach (['owner', 'other'] as $suffix) {
        $username = $usernamePrefix . '-' . $suffix;
        $email = $username . '@example.invalid';
        $insertUser->bind_param('sss', $username, $email, $passwordHash);
        $insertUser->execute();
        $testUserIds[] = (int) $conn->insert_id;
    }
    $insertUser->close();
    [$customerId, $otherCustomerId] = $testUserIds;

    $insertAdmin = $conn->prepare('INSERT INTO admin (email, password) VALUES (?, ?)');
    $insertAdmin->bind_param('ss', $adminEmail, $passwordHash);
    $insertAdmin->execute();
    $testAdminId = (int) $conn->insert_id;
    $insertAdmin->close();

    storeNotificationOrderPlaced($conn, $customerId, $orderId);
    storeNotificationOrderPlaced($conn, $customerId, $orderId);
    foreach (['processing', 'shipped', 'delivered', 'cancelled'] as $status) {
        storeNotificationOrderStatus($conn, $customerId, $orderId, $status);
        storeNotificationOrderStatus($conn, $customerId, $orderId, $status);
    }
    storeNotificationOrderPaymentCompleted($conn, $customerId, $orderId);
    storeNotificationOrderPaymentCompleted($conn, $customerId, $orderId);
    foreach (['product_added', 'product_updated', 'product_archived', 'product_restored'] as $event) {
        storeNotificationProductStatus($conn, $event, $productId, 'Staging-only test product');
    }

    $customerOrderCount = (int) $conn->query(
        "SELECT COUNT(*) FROM store_activity_notifications
         WHERE recipient_type = 'customer' AND recipient_id = $customerId AND entity_id = $orderId"
    )->fetch_row()[0];
    $adminOrderCount = (int) $conn->query(
        "SELECT COUNT(*) FROM store_activity_notifications
         WHERE recipient_type = 'admin' AND recipient_id = $testAdminId AND entity_id = $orderId"
    )->fetch_row()[0];
    $productAdminCount = (int) $conn->query(
        "SELECT COUNT(*) FROM store_activity_notifications
         WHERE recipient_type = 'admin' AND recipient_id = $testAdminId AND entity_id = $productId"
    )->fetch_row()[0];
    $assert($customerOrderCount === 6, 'placement, fulfillment, and payment events create one customer notification each despite retries');
    $assert($adminOrderCount === 6, 'order and payment events are deduplicated for the scoped admin recipient');
    $assert($productAdminCount === 4, 'product events remain available to administrators');
    $assert(
        orderFulfillmentNextStatuses('processing') === ['shipped', 'cancelled']
            && orderFulfillmentNextStatuses('shipped') === ['delivered'],
        'notification event statuses match the existing fulfillment transition map'
    );

    $ownerFeed = storeNotificationList($conn, 'customer', $customerId, 50);
    $otherFeed = storeNotificationList($conn, 'customer', $otherCustomerId, 50);
    $assert(count($ownerFeed['notifications']) === 6 && $otherFeed['notifications'] === [], 'notification reads are scoped to the authenticated customer recipient');
    $notificationId = (int) $ownerFeed['notifications'][0]['id'];
    storeNotificationApplyAction($conn, 'read', 'customer', $otherCustomerId, $notificationId);
    $readState = $conn->prepare('SELECT read_at FROM store_activity_notifications WHERE id = ?');
    $readState->bind_param('i', $notificationId);
    $readState->execute();
    $assert($readState->get_result()->fetch_assoc()['read_at'] === null, 'another customer cannot mark an item read');
    $readState->close();

    storeNotificationApplyAction($conn, 'read', 'customer', $customerId, $notificationId);
    $ownerFeed = storeNotificationList($conn, 'customer', $customerId, 50);
    $assert($ownerFeed['unread_count'] === 5, 'the owner can mark their notification read');
    storeNotificationApplyAction($conn, 'delete', 'customer', $otherCustomerId, $notificationId);
    $ownerFeed = storeNotificationList($conn, 'customer', $customerId, 50);
    $assert(count($ownerFeed['notifications']) === 6, 'another customer cannot delete an item');
    storeNotificationApplyAction($conn, 'delete', 'customer', $customerId, $notificationId);
    storeNotificationApplyAction($conn, 'delete', 'customer', $customerId, $notificationId);
    $ownerFeed = storeNotificationList($conn, 'customer', $customerId, 50);
    $assert(count($ownerFeed['notifications']) === 5, 'individual deletion is owner-scoped and idempotent');

    storeNotificationOrderStatus($conn, $customerId, $orderId, 'cancelled');
    $afterRetry = (int) $conn->query(
        "SELECT COUNT(*) FROM store_activity_notifications
         WHERE recipient_type = 'customer' AND recipient_id = $customerId AND entity_id = $orderId"
    )->fetch_row()[0];
    $assert($afterRetry === 6, 'a deleted notification retains its deduplication key after a repeated event');

    storeNotificationApplyAction($conn, 'read_all', 'customer', $customerId);
    $assert(storeNotificationList($conn, 'customer', $customerId, 50)['unread_count'] === 0, 'mark all read is restricted to the owner');
    storeNotificationApplyAction($conn, 'clear_all', 'customer', $customerId);
    $assert(storeNotificationList($conn, 'customer', $customerId, 50)['notifications'] === [], 'clear all hides the owner’s complete feed');
    $assert(storeNotificationList($conn, 'customer', $otherCustomerId, 50)['notifications'] === [], 'clear all does not affect other customer feeds');

    $adminFeed = storeNotificationList($conn, 'admin', $testAdminId, 50);
    $assert(count($adminFeed['notifications']) === 10, 'the admin activity feed contains the test order and product events');
    $adminNotificationId = (int) $adminFeed['notifications'][0]['id'];
    storeNotificationApplyAction($conn, 'delete', 'customer', $customerId, $adminNotificationId);
    $assert(count(storeNotificationList($conn, 'admin', $testAdminId, 50)['notifications']) === 10, 'a customer cannot remove an admin activity item');
    storeNotificationApplyAction($conn, 'delete', 'admin', $testAdminId, $adminNotificationId);
    storeNotificationApplyAction($conn, 'clear_all', 'admin', $testAdminId);
    $assert(storeNotificationList($conn, 'admin', $testAdminId, 50)['notifications'] === [], 'admin individual removal and clear all are supported');

    $_SESSION = [];
    $_SESSION['csrf_token'] = str_repeat('a', 64);
    $_SESSION['admin_csrf_token'] = str_repeat('b', 64);
    $assert(isValidSessionCsrfToken(str_repeat('a', 64)), 'customer notification mutations accept the matching CSRF token');
    $assert(!isValidSessionCsrfToken(str_repeat('b', 64)), 'customer notification mutations reject a mismatched CSRF token');
    $assert(isValidSessionCsrfToken(str_repeat('b', 64), 'admin_csrf_token'), 'admin notification mutations use their role-specific CSRF token');
    try {
        storeNotificationList($conn, 'invalid', $customerId);
        $assert(false, 'invalid notification roles are rejected');
    } catch (InvalidArgumentException $error) {
        $assert(true, 'invalid notification roles are rejected');
    }

    foreach (['shipped', 'delivered', 'cancelled', 'payment_completed'] as $eventType) {
        $emailKeys[$eventType] = storeNotificationQueueOrderEmail($conn, $customerId, $orderId, $eventType);
        $duplicateKey = storeNotificationQueueOrderEmail($conn, $customerId, $orderId, $eventType);
        $assert($emailKeys[$eventType] !== null && $emailKeys[$eventType] === $duplicateKey, $eventType . ' email queueing is idempotent');
        $assert(storeNotificationDeliverOrderEmail($conn, $emailKeys[$eventType]), $eventType . ' email delivers through the isolated test transport');
        $assert(!storeNotificationDeliverOrderEmail($conn, $emailKeys[$eventType]), $eventType . ' email is not redelivered after success');
    }
    $sentOutboxCount = (int) $conn->query(
        "SELECT COUNT(*) FROM order_event_email_outbox
         WHERE customer_id = $customerId AND order_group_id = $orderId AND delivery_status = 'sent'"
    )->fetch_row()[0];
    $assert($sentOutboxCount === 4 && count($deliveryCalls) === 4, 'the four required order-event emails are each delivered once in the test transport');

    $failedKey = storeNotificationQueueOrderEmail($conn, $customerId, $failedEmailOrderId, 'cancelled');
    $assert($failedKey !== null && !storeNotificationDeliverOrderEmail($conn, $failedKey), 'a test transport failure returns safely and leaves the email queued');
    $failedState = $conn->prepare('SELECT delivery_status, attempt_count FROM order_event_email_outbox WHERE event_key = ?');
    $failedState->bind_param('s', $failedKey);
    $failedState->execute();
    $failedRow = $failedState->get_result()->fetch_assoc();
    $failedState->close();
    $assert($failedRow['delivery_status'] === 'queued' && (int) $failedRow['attempt_count'] === 1, 'failed email delivery remains queued for retry');
    $retry = $conn->prepare(
        'UPDATE order_event_email_outbox SET next_attempt_at = UTC_TIMESTAMP() WHERE event_key = ?'
    );
    $retry->bind_param('s', $failedKey);
    $retry->execute();
    $retry->close();
    $assert(storeNotificationDeliverOrderEmail($conn, $failedKey), 'a transient email failure can be retried');
    $assert(!storeNotificationDeliverOrderEmail($conn, $failedKey), 'a successfully retried email remains one-time');

    $safeEmailBodies = true;
    foreach ($emailKeys as $eventKey) {
        $emailBodyStatement = $conn->prepare('SELECT body FROM order_event_email_outbox WHERE event_key = ?');
        $emailBodyStatement->bind_param('s', $eventKey);
        $emailBodyStatement->execute();
        $emailBody = (string) $emailBodyStatement->get_result()->fetch_row()[0];
        $emailBodyStatement->close();
        $safeEmailBodies = $safeEmailBodies
            && stripos($emailBody, 'password') === false
            && stripos($emailBody, 'token') === false;
    }
    $assert($safeEmailBodies, 'order email bodies contain no credentials or verification/reset tokens');
} finally {
    if ($testUserIds !== []) {
        $deleteNotifications = $conn->prepare(
            "DELETE FROM store_activity_notifications
             WHERE (recipient_type = 'customer' AND recipient_id IN (?, ?))
                OR (recipient_type = 'admin' AND recipient_id = ?)
                OR entity_id IN (?, ?, ?)"
        );
        $deleteNotifications->bind_param(
            'iiiiii',
            $testUserIds[0],
            $testUserIds[1],
            $testAdminId,
            $orderIds[0],
            $orderIds[1],
            $productId
        );
        $deleteNotifications->execute();
        $deleteNotifications->close();
        $deleteOutbox = $conn->prepare('DELETE FROM order_event_email_outbox WHERE customer_id IN (?, ?)');
        $deleteOutbox->bind_param('ii', $testUserIds[0], $testUserIds[1]);
        $deleteOutbox->execute();
        $deleteOutbox->close();
    }
    if ($testAdminId > 0) {
        $deleteAdmin = $conn->prepare('DELETE FROM admin WHERE id = ?');
        $deleteAdmin->bind_param('i', $testAdminId);
        $deleteAdmin->execute();
        $deleteAdmin->close();
    }
    if ($testUserIds !== []) {
        $deleteUsers = $conn->prepare('DELETE FROM users WHERE id IN (?, ?)');
        $deleteUsers->bind_param('ii', $testUserIds[0], $testUserIds[1]);
        $deleteUsers->execute();
        $deleteUsers->close();
    }
    foreach ($baseline as $table => $expected) {
        $assert($count($table) === $expected, 'staging ' . $table . ' returns to baseline after synthetic tests');
    }
}
