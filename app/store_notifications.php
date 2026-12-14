<?php

declare(strict_types=1);

require_once __DIR__ . '/account_security.php';

const STORE_NOTIFICATION_EVENTS = [
    'order_placed',
    'order_status',
    'product_added',
    'product_updated',
    'product_archived',
    'product_restored',
];

const STORE_ORDER_EMAIL_EVENTS = [
    'order_confirmed',
    'shipped',
    'delivered',
    'cancelled',
    'payment_completed',
];

function storeNotificationSchemaAvailable(mysqli $conn): bool
{
    $result = $conn->query("SHOW TABLES LIKE 'store_activity_notifications'");
    return $result->num_rows === 1;
}

function storeNotificationList(mysqli $conn, string $recipientType, int $recipientId, int $limit = 8): array
{
    if (!in_array($recipientType, ['customer', 'admin'], true) || $recipientId < 1 || $limit < 1 || $limit > 50) {
        throw new InvalidArgumentException('Invalid notification recipient.');
    }

    $count = $conn->prepare(
        'SELECT COUNT(*) FROM store_activity_notifications
         WHERE recipient_type = ? AND recipient_id = ? AND read_at IS NULL AND deleted_at IS NULL'
    );
    $count->bind_param('si', $recipientType, $recipientId);
    $count->execute();
    $unreadCount = (int) $count->get_result()->fetch_row()[0];
    $count->close();

    $list = $conn->prepare(
        'SELECT id, event_type, title, message, target_url, created_at, read_at
         FROM store_activity_notifications
         WHERE recipient_type = ? AND recipient_id = ? AND deleted_at IS NULL
         ORDER BY id DESC LIMIT ?'
    );
    $list->bind_param('sii', $recipientType, $recipientId, $limit);
    $list->execute();
    $items = $list->get_result()->fetch_all(MYSQLI_ASSOC);
    $list->close();

    return ['unread_count' => $unreadCount, 'notifications' => $items];
}

function storeNotificationApplyAction(
    mysqli $conn,
    string $action,
    string $recipientType,
    int $recipientId,
    ?int $notificationId = null
): void {
    if (!in_array($recipientType, ['customer', 'admin'], true) || $recipientId < 1) {
        throw new InvalidArgumentException('Invalid notification recipient.');
    }

    if ($action === 'read_all' || $action === 'clear_all') {
        $statement = $action === 'read_all'
            ? $conn->prepare(
                'UPDATE store_activity_notifications SET read_at = CURRENT_TIMESTAMP
                 WHERE recipient_type = ? AND recipient_id = ? AND read_at IS NULL AND deleted_at IS NULL'
            )
            : $conn->prepare(
                'UPDATE store_activity_notifications SET deleted_at = CURRENT_TIMESTAMP
                 WHERE recipient_type = ? AND recipient_id = ? AND deleted_at IS NULL'
            );
        $statement->bind_param('si', $recipientType, $recipientId);
    } elseif (in_array($action, ['read', 'delete'], true) && $notificationId !== null && $notificationId > 0) {
        $statement = $action === 'read'
            ? $conn->prepare(
                'UPDATE store_activity_notifications SET read_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND recipient_type = ? AND recipient_id = ? AND read_at IS NULL AND deleted_at IS NULL'
            )
            : $conn->prepare(
                'UPDATE store_activity_notifications SET deleted_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND recipient_type = ? AND recipient_id = ? AND deleted_at IS NULL'
            );
        $statement->bind_param('isi', $notificationId, $recipientType, $recipientId);
    } else {
        throw new InvalidArgumentException('Invalid notification action.');
    }
    $statement->execute();
    $statement->close();
}

function storeNotificationRecipients(mysqli $conn, string $eventType, int $customerId): array
{
    $targets = [];
    if (in_array($eventType, ['order_placed', 'order_status'], true)) {
        if ($customerId < 1) {
            throw new InvalidArgumentException('Order notifications require a customer recipient.');
        }
        $customerStatement = $conn->prepare('SELECT id FROM users WHERE id = ?');
        $customerStatement->bind_param('i', $customerId);
        $customerStatement->execute();
        $customer = $customerStatement->get_result()->fetch_assoc();
        $customerStatement->close();
        if ($customer === null) {
            throw new RuntimeException('Order notification customer was not found.');
        }
        $targets[] = ['type' => 'customer', 'id' => $customerId];
    }

    if (in_array($eventType, STORE_NOTIFICATION_EVENTS, true)) {
        $admins = $conn->query('SELECT id FROM admin ORDER BY id');
        foreach ($admins->fetch_all(MYSQLI_ASSOC) as $admin) {
            $targets[] = ['type' => 'admin', 'id' => (int) $admin['id']];
        }
        $admins->free();
    }

    return $targets;
}

function storeNotificationInsert(
    mysqli $conn,
    string $eventType,
    int $entityId,
    int $customerId,
    string $title,
    string $message,
    string $customerUrl,
    string $adminUrl,
    ?string $eventDiscriminator = null
): void {
    if (!in_array($eventType, STORE_NOTIFICATION_EVENTS, true) || $entityId < 1 || $title === '' || $message === '') {
        throw new InvalidArgumentException('Invalid store activity notification.');
    }
    if (!storeNotificationSchemaAvailable($conn)) {
        error_log('Store activity notification skipped because its migration is not applied.');
        return;
    }

    $targets = storeNotificationRecipients($conn, $eventType, $customerId);
    $eventKey = $eventDiscriminator === null
        ? bin2hex(random_bytes(16))
        : substr(hash('sha256', $eventType . ':' . $entityId . ':' . $eventDiscriminator), 0, 32);
    $statement = $conn->prepare(
        'INSERT IGNORE INTO store_activity_notifications
         (recipient_type, recipient_id, event_key, event_type, entity_id, title, message, target_url)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($targets as $target) {
        $role = $target['type'];
        $recipientId = $target['id'];
        $targetUrl = $role === 'customer' ? $customerUrl : $adminUrl;
        $statement->bind_param(
            'sississs',
            $role,
            $recipientId,
            $eventKey,
            $eventType,
            $entityId,
            $title,
            $message,
            $targetUrl
        );
        $statement->execute();
    }

    $statement->close();
}

function storeNotificationOrderPlaced(mysqli $conn, int $customerId, int $orderGroupId): void
{
    if ($customerId < 1 || $orderGroupId < 1) {
        throw new InvalidArgumentException('Invalid order notification details.');
    }
    storeNotificationInsert(
        $conn,
        'order_placed',
        $orderGroupId,
        $customerId,
        'Order received',
        'Your order #' . $orderGroupId . ' has been placed and is awaiting processing.',
        'my_orders.php',
        'view_orders.php',
        'placed'
    );
}

function storeNotificationOrderStatus(
    mysqli $conn,
    int $customerId,
    int $orderGroupId,
    string $status
): void {
    $labels = [
        'processing' => 'processing',
        'shipped' => 'shipped',
        'delivered' => 'delivered',
        'cancelled' => 'cancelled',
    ];
    if ($customerId < 1 || $orderGroupId < 1 || !isset($labels[$status])) {
        throw new InvalidArgumentException('Invalid order status notification details.');
    }
    $label = $labels[$status];
    storeNotificationInsert(
        $conn,
        'order_status',
        $orderGroupId,
        $customerId,
        'Order #' . $orderGroupId . ' ' . $label,
        'The status of your order has changed to ' . $label . '.',
        'my_orders.php',
        'view_orders.php',
        'fulfillment:' . $status
    );
}

function storeNotificationOrderPaymentCompleted(mysqli $conn, int $customerId, int $orderGroupId): void
{
    if ($customerId < 1 || $orderGroupId < 1) {
        throw new InvalidArgumentException('Invalid payment notification details.');
    }
    storeNotificationInsert(
        $conn,
        'order_status',
        $orderGroupId,
        $customerId,
        'Payment completed for order #' . $orderGroupId,
        'Payment for your order #' . $orderGroupId . ' has been completed.',
        'my_orders.php',
        'view_orders.php',
        'payment:completed'
    );
}

function storeNotificationOrderEmailKey(int $customerId, int $orderGroupId, string $eventType): string
{
    if (
        $customerId < 1 ||
        $orderGroupId < 1 ||
        !in_array($eventType, STORE_ORDER_EMAIL_EVENTS, true)
    ) {
        throw new InvalidArgumentException('Invalid order email event.');
    }

    return hash('sha256', 'order-email:' . $customerId . ':' . $orderGroupId . ':' . $eventType);
}

function storeNotificationQueueOrderEmail(
    mysqli $conn,
    int $customerId,
    int $orderGroupId,
    string $eventType
): ?string {
    if (
        $customerId < 1 ||
        $orderGroupId < 1 ||
        !in_array($eventType, STORE_ORDER_EMAIL_EVENTS, true)
    ) {
        throw new InvalidArgumentException('Invalid order email details.');
    }

    $orderUrl = appPublicPageUrl('my_orders.php');
    if ($orderUrl === null) {
        error_log('Order event email queued without a valid public application URL.');
        return null;
    }

    $customerStatement = $conn->prepare(
        'SELECT email, username FROM users WHERE id = ? AND email_verified = 1 LIMIT 1'
    );
    $customerStatement->bind_param('i', $customerId);
    $customerStatement->execute();
    $customer = $customerStatement->get_result()->fetch_assoc();
    $customerStatement->close();
    if ($customer === null || filter_var($customer['email'], FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }

    require_once __DIR__ . '/email_templates.php';

    if ($eventType === 'order_confirmed') {
        $linesStmt = $conn->prepare(
            'SELECT product_name_snapshot AS product_name, quantity, total_price
             FROM orders
             WHERE (id = ? OR order_id = ?) AND user_id = ? AND customer_deleted_at IS NULL'
        );
        $linesStmt->bind_param('iii', $orderGroupId, $orderGroupId, $customerId);
        $linesStmt->execute();
        $orderLines = $linesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $linesStmt->close();

        $codStmt = $conn->prepare(
            'SELECT address, phone FROM cod WHERE (order_id = ? OR order_id IN (SELECT id FROM orders WHERE order_id = ?)) AND user_id = ? LIMIT 1'
        );
        $codStmt->bind_param('iii', $orderGroupId, $orderGroupId, $customerId);
        $codStmt->execute();
        $codRow = $codStmt->get_result()->fetch_assoc();
        $codStmt->close();

        $deliveryDetails = [
            'recipient_name' => (string) ($customer['username'] ?? 'Valued Customer'),
            'address' => (string) ($codRow['address'] ?? 'Address on file'),
            'phone' => (string) ($codRow['phone'] ?? ''),
        ];

        $payload = buildOrderConfirmationEmail($orderGroupId, $orderLines, $deliveryDetails, $orderUrl);
    } else {
        $payload = buildOrderStatusEmail($orderGroupId, $eventType, $orderUrl);
    }

    $subject = (string) $payload['subject'];
    $body = (string) $payload['text'];
    $htmlBody = (string) $payload['html'];

    $eventKey = storeNotificationOrderEmailKey($customerId, $orderGroupId, $eventType);
    $statement = $conn->prepare(
        "INSERT IGNORE INTO order_event_email_outbox
         (event_key, order_group_id, customer_id, recipient_email, event_type, subject, body, html_body, next_attempt_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())"
    );
    $statement->bind_param(
        'siisssss',
        $eventKey,
        $orderGroupId,
        $customerId,
        $customer['email'],
        $eventType,
        $subject,
        $body,
        $htmlBody
    );
    $statement->execute();
    $statement->close();

    return $eventKey;
}

function storeNotificationQueueOrderEmailSafely(
    mysqli $conn,
    int $customerId,
    int $orderGroupId,
    string $eventType
): ?string {
    try {
        return storeNotificationQueueOrderEmail($conn, $customerId, $orderGroupId, $eventType);
    } catch (Throwable $error) {
        error_log('Order event email could not be queued: ' . $error->getMessage());
        return null;
    }
}

function storeNotificationDeliverOrderEmail(mysqli $conn, string $eventKey): bool
{
    if (preg_match('/\A[a-f0-9]{64}\z/', $eventKey) !== 1) {
        throw new InvalidArgumentException('Invalid order email key.');
    }

    try {
        $conn->begin_transaction();
        $statement = $conn->prepare(
            'SELECT recipient_email, subject, body, html_body, delivery_status, attempt_count, claimed_at, next_attempt_at
             FROM order_event_email_outbox WHERE event_key = ? FOR UPDATE'
        );
        $statement->bind_param('s', $eventKey);
        $statement->execute();
        $email = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($email === null || $email['delivery_status'] === 'sent' || $email['delivery_status'] === 'failed') {
            $conn->commit();
            return false;
        }

        $now = time();
        $claimedAt = $email['claimed_at'] === null ? 0 : strtotime($email['claimed_at'] . ' UTC');
        $nextAttemptAt = $email['next_attempt_at'] === null ? 0 : strtotime($email['next_attempt_at'] . ' UTC');
        if (
            ($email['delivery_status'] === 'sending' && $claimedAt > $now - 300) ||
            ($email['delivery_status'] === 'queued' && $nextAttemptAt > $now)
        ) {
            $conn->commit();
            return false;
        }

        $claim = $conn->prepare(
            "UPDATE order_event_email_outbox
             SET delivery_status = 'sending', attempt_count = attempt_count + 1, claimed_at = UTC_TIMESTAMP()
             WHERE event_key = ?"
        );
        $claim->bind_param('s', $eventKey);
        $claim->execute();
        $claim->close();
        $conn->commit();
    } catch (Throwable $error) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log('Order event email transaction rollback failed.');
        }
        error_log('Order event email could not be claimed.');
        return false;
    }

    $delivered = false;
    try {
        $htmlBody = isset($email['html_body']) && is_string($email['html_body']) && $email['html_body'] !== ''
            ? $email['html_body']
            : null;
        $delivered = appAuthSendEmail(
            (string) $email['recipient_email'],
            (string) $email['subject'],
            (string) $email['body'],
            $htmlBody
        );
    } catch (Throwable $error) {
        error_log('Order event email delivery failed.');
    }

    try {
        if ($delivered) {
            $finish = $conn->prepare(
                "UPDATE order_event_email_outbox
                 SET delivery_status = 'sent', claimed_at = NULL, sent_at = UTC_TIMESTAMP(), next_attempt_at = '1970-01-01 00:00:00'
                 WHERE event_key = ? AND delivery_status = 'sending'"
            );
        } else {
            $finish = $conn->prepare(
                "UPDATE order_event_email_outbox
                 SET delivery_status = IF(attempt_count >= 5, 'failed', 'queued'),
                     claimed_at = NULL,
                     next_attempt_at = IF(attempt_count >= 5, '1970-01-01 00:00:00', DATE_ADD(UTC_TIMESTAMP(), INTERVAL LEAST(15 * POW(2, attempt_count - 1), 240) MINUTE))
                 WHERE event_key = ? AND delivery_status = 'sending'"
            );
        }
        $finish->bind_param('s', $eventKey);
        $finish->execute();
        $finish->close();
    } catch (Throwable $error) {
        error_log('Order event email delivery state could not be saved.');
        return false;
    }

    return $delivered;
}

function storeNotificationDeliverPendingOrderEmails(mysqli $conn, int $limit = 5): void
{
    if ($limit < 1 || $limit > 20) {
        throw new InvalidArgumentException('Invalid pending email delivery limit.');
    }

    $result = $conn->query(
        "SELECT event_key FROM order_event_email_outbox
         WHERE (delivery_status = 'queued' AND next_attempt_at <= UTC_TIMESTAMP())
            OR (delivery_status = 'sending' AND claimed_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE))
         ORDER BY created_at LIMIT " . (int) $limit
    );
    $keys = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    foreach ($keys as $row) {
        storeNotificationDeliverOrderEmail($conn, (string) $row['event_key']);
    }
}

/**
 * Manually retry delivery of a queued or failed order event email.
 */
function storeNotificationRetryOrderEmail(mysqli $conn, string $eventKey): bool
{
    if (preg_match('/\A[a-f0-9]{64}\z/', $eventKey) !== 1) {
        return false;
    }

    $reset = $conn->prepare(
        "UPDATE order_event_email_outbox
         SET delivery_status = 'queued', claimed_at = NULL, next_attempt_at = '1970-01-01 00:00:00'
         WHERE event_key = ? AND delivery_status IN ('failed', 'queued')"
    );
    $reset->bind_param('s', $eventKey);
    $reset->execute();
    $affected = $reset->affected_rows;
    $reset->close();

    if ($affected < 1) {
        // Could already be queued or sending, still attempt delivery
    }

    return storeNotificationDeliverOrderEmail($conn, $eventKey);
}

/**
 * Retrieve aggregate outbox metrics for the email monitoring dashboard.
 */
function storeNotificationGetOutboxStats(mysqli $conn): array
{
    $res = $conn->query(
        "SELECT
            COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN delivery_status = 'sent' THEN 1 ELSE 0 END), 0) AS sent_count,
            COALESCE(SUM(CASE WHEN delivery_status IN ('queued', 'sending') THEN 1 ELSE 0 END), 0) AS queued_count,
            COALESCE(SUM(CASE WHEN delivery_status = 'failed' THEN 1 ELSE 0 END), 0) AS failed_count
         FROM order_event_email_outbox"
    );

    $row = $res ? $res->fetch_assoc() : null;
    return [
        'total' => (int) ($row['total_count'] ?? 0),
        'sent' => (int) ($row['sent_count'] ?? 0),
        'queued' => (int) ($row['queued_count'] ?? 0),
        'failed' => (int) ($row['failed_count'] ?? 0),
    ];
}


function storeNotificationProductStatus(
    mysqli $conn,
    string $eventType,
    int $productId,
    string $productName
): void {
    $events = [
        'product_added' => ['Product added', ' was added to the catalog.'],
        'product_updated' => ['Product details updated', ' was updated in the catalog.'],
        'product_archived' => ['Product archived', ' is now archived and unavailable for purchase.'],
        'product_restored' => ['Product restored', ' is active again in its saved catalog location.'],
    ];
    if (!isset($events[$eventType]) || $productId < 1 || trim($productName) === '') {
        throw new InvalidArgumentException('Invalid product notification details.');
    }
    [$title, $description] = $events[$eventType];
    storeNotificationInsert(
        $conn,
        $eventType,
        $productId,
        0,
        $title,
        trim($productName) . $description,
        'Home.php',
        'dashboard.php'
    );
}
