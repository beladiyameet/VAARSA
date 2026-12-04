<?php

declare(strict_types=1);

require_once __DIR__ . '/admin_auth.php';

/**
 * Check if the order_returns table is available.
 */
function returnsSchemaAvailable(mysqli $conn): bool
{
    $res = $conn->query("SHOW TABLES LIKE 'order_returns'");
    return $res instanceof mysqli_result && $res->num_rows === 1;
}

/**
 * Check if a specific order group can be returned by the customer.
 * Allowed if:
 * 1. The order belongs to the customer.
 * 2. The order has fulfillment_status = 'delivered' (or 'completed').
 * 3. The order was placed within the last 7 days.
 * 4. No pending or approved return request already exists.
 */
function canOrderBeReturned(mysqli $conn, int $userId, int $orderGroupId): array
{
    if (!returnsSchemaAvailable($conn) || $userId <= 0 || $orderGroupId <= 0) {
        return [
            'eligible' => false,
            'has_existing' => false,
            'reason' => 'Returns are currently unavailable.',
        ];
    }

    // Check for existing return request
    $stmtCheck = $conn->prepare(
        'SELECT id, request_type, reason, customer_notes, status, admin_notes, created_at
         FROM order_returns
         WHERE user_id = ? AND order_id = ?
         ORDER BY id DESC LIMIT 1'
    );
    $stmtCheck->bind_param('ii', $userId, $orderGroupId);
    $stmtCheck->execute();
    $existing = $stmtCheck->get_result()->fetch_assoc();
    $stmtCheck->close();

    if ($existing !== null && in_array(strtolower((string) ($existing['status'] ?? '')), ['pending', 'approved', 'completed'], true)) {
        return [
            'eligible' => false,
            'has_existing' => true,
            'existing' => $existing,
            'reason' => 'A return or replacement request is already on file for this order.',
        ];
    }

    // Fetch order fulfillment status and date
    $stmtOrder = $conn->prepare(
        'SELECT id, order_id, fulfillment_status, order_date, total_price, quantity
         FROM orders
         WHERE user_id = ? AND (order_id = ? OR id = ?) AND customer_deleted_at IS NULL
         ORDER BY id ASC'
    );
    $stmtOrder->bind_param('iii', $userId, $orderGroupId, $orderGroupId);
    $stmtOrder->execute();
    $lines = $stmtOrder->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtOrder->close();

    if (empty($lines)) {
        return [
            'eligible' => false,
            'has_existing' => false,
            'reason' => 'Order not found.',
        ];
    }

    $firstLine = $lines[0];
    $status = strtolower((string) ($firstLine['fulfillment_status'] ?? ''));

    // Must be delivered
    if (!in_array($status, ['delivered', 'completed'], true)) {
        return [
            'eligible' => false,
            'has_existing' => false,
            'reason' => 'Returns and replacements are only available for delivered orders.',
        ];
    }

    // Check 7-day window from delivery date if available, or grace period from order_date
    $orderTimestamp = strtotime((string) $firstLine['order_date']);
    $sevenDaysAgo = time() - (7 * 86400);

    // Check if store_activity_notifications recorded delivery
    $deliveryTime = null;
    $notifStmt = $conn->prepare(
        "SELECT UNIX_TIMESTAMP(created_at) AS delivered_ts 
         FROM store_activity_notifications 
         WHERE recipient_type = 'customer' AND recipient_id = ? AND entity_id = ? AND message LIKE '%delivered%' 
         ORDER BY id DESC LIMIT 1"
    );
    if ($notifStmt) {
        $notifStmt->bind_param('ii', $userId, $orderGroupId);
        $notifStmt->execute();
        $notifRes = $notifStmt->get_result()->fetch_assoc();
        $notifStmt->close();
        if ($notifRes && !empty($notifRes['delivered_ts'])) {
            $deliveryTime = (int) $notifRes['delivered_ts'];
        }
    }

    // If delivery timestamp exists, enforce 7 days from delivery.
    // If no notification exists, allow 14 days from order placement (transit + 7-day return).
    $isExpired = $deliveryTime !== null
        ? ($deliveryTime < $sevenDaysAgo)
        : ($orderTimestamp < (time() - (14 * 86400)));

    if ($isExpired) {
        return [
            'eligible' => false,
            'has_existing' => false,
            'reason' => 'The 7-day return and replacement window has passed.',
        ];
    }

    return [
        'eligible' => true,
        'has_existing' => false,
        'order' => $firstLine,
        'lines' => $lines,
    ];
}

/**
 * Submit a customer return or replacement request.
 */
function createReturnRequest(
    mysqli $conn,
    int $userId,
    int $orderGroupId,
    string $requestType,
    string $reason,
    string $notes = ''
): int {
    if (!returnsSchemaAvailable($conn)) {
        throw new RuntimeException('The returns database table is not installed.');
    }

    $allowedTypes = ['return_refund', 'replacement'];
    if (!in_array($requestType, $allowedTypes, true)) {
        throw new InvalidArgumentException('Invalid request type. Select Return for Refund or Replacement.');
    }

    $reason = trim($reason);
    if ($reason === '') {
        throw new InvalidArgumentException('Please provide a reason for the return or replacement.');
    }
    if (mb_strlen($reason) > 255) {
        throw new InvalidArgumentException('The return reason is too long (maximum 255 characters).');
    }

    $notes = trim($notes);
    if (mb_strlen($notes) > 2000) {
        throw new InvalidArgumentException('Customer notes cannot exceed 2000 characters.');
    }

    $eligibility = canOrderBeReturned($conn, $userId, $orderGroupId);
    if (!$eligibility['eligible']) {
        throw new RuntimeException($eligibility['reason']);
    }

    $stmt = $conn->prepare(
        'INSERT INTO order_returns (order_id, user_id, request_type, reason, customer_notes, status)
         VALUES (?, ?, ?, ?, ?, "pending")'
    );
    $stmt->bind_param('iisss', $orderGroupId, $userId, $requestType, $reason, $notes);
    $stmt->execute();
    $insertId = (int) $stmt->insert_id;
    $stmt->close();

    // Log notification for administrators
    if ($insertId > 0) {
        $notifRes = $conn->query("SHOW TABLES LIKE 'store_activity_notifications'");
        if ($notifRes instanceof mysqli_result && $notifRes->num_rows === 1) {
            $eventKey = md5('return_' . $insertId . '_' . time());
            $typeLabel = $requestType === 'replacement' ? 'Replacement' : 'Return & Refund';
            $title = "New $typeLabel Request #$insertId";
            $msg = "Customer #$userId submitted a $typeLabel request for Order #$orderGroupId ($reason).";
            $target = "order_returns.php?status=pending";
            $stmtN = $conn->prepare(
                "INSERT INTO store_activity_notifications (recipient_type, recipient_id, event_key, event_type, entity_id, title, message, target_url, created_at)
                 VALUES ('admin', 0, ?, 'order_status', ?, ?, ?, ?, NOW())"
            );
            if ($stmtN) {
                $stmtN->bind_param('sisss', $eventKey, $orderGroupId, $title, $msg, $target);
                $stmtN->execute();
                $stmtN->close();
            }
        }
    }

    return $insertId;
}

/**
 * Get all return requests for a specific customer.
 */
function getReturnRequestsForUser(mysqli $conn, int $userId): array
{
    if (!returnsSchemaAvailable($conn) || $userId <= 0) {
        return [];
    }

    $stmt = $conn->prepare(
        'SELECT r.*,
                COALESCE(
                    (SELECT GROUP_CONCAT(COALESCE(o.product_name_snapshot, p.name, "Product") SEPARATOR ", ")
                     FROM orders o
                     LEFT JOIN products p ON o.unified_product_id = p.id
                     WHERE (o.order_id = r.order_id OR o.id = r.order_id)
                    ),
                    "Order #"
                ) AS items_summary
         FROM order_returns r
         WHERE r.user_id = ?
         ORDER BY r.id DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/**
 * Get all return requests for the Admin Panel with optional status filter.
 */
function getAllReturnRequestsForAdmin(mysqli $conn, string $statusFilter = 'all'): array
{
    if (!returnsSchemaAvailable($conn)) {
        return [];
    }

    $whereClause = '';
    $validStatuses = ['pending', 'approved', 'rejected', 'completed'];
    if (in_array($statusFilter, $validStatuses, true)) {
        $whereClause = 'WHERE r.status = "' . $conn->real_escape_string($statusFilter) . '"';
    }

    $sql = "SELECT r.*, u.username, u.email,
                   COALESCE(
                       (SELECT GROUP_CONCAT(COALESCE(o.product_name_snapshot, p.name, 'Product') SEPARATOR ', ')
                        FROM orders o
                        LEFT JOIN products p ON o.unified_product_id = p.id
                        WHERE (o.order_id = r.order_id OR o.id = r.order_id)
                       ),
                       CONCAT('Order #', r.order_id)
                   ) AS items_summary,
                   COALESCE(
                       (SELECT SUM(o.total_price * o.quantity)
                        FROM orders o
                        WHERE (o.order_id = r.order_id OR o.id = r.order_id)
                       ),
                       0.00
                   ) AS order_total
            FROM order_returns r
            LEFT JOIN users u ON r.user_id = u.id
            $whereClause
            ORDER BY r.id DESC";

    $res = $conn->query($sql);
    if (!$res) {
        return [];
    }

    return $res->fetch_all(MYSQLI_ASSOC);
}

/**
 * Update the status of a return request and log to admin audit trail.
 */
function updateReturnRequestStatus(
    mysqli $conn,
    int $returnId,
    string $newStatus,
    string $adminNotes,
    string $adminUsername = 'Admin'
): bool {
    if (!returnsSchemaAvailable($conn) || $returnId <= 0) {
        return false;
    }

    $validStatuses = ['pending', 'approved', 'rejected', 'completed'];
    if (!in_array($newStatus, $validStatuses, true)) {
        throw new InvalidArgumentException('Invalid return request status.');
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT status FROM order_returns WHERE id = ? FOR UPDATE');
        $stmt->bind_param('i', $returnId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            $conn->rollback();
            return false;
        }

        $currentStatus = strtolower((string) $row['status']);
        $allowedTransitions = [
            'pending' => ['pending', 'approved', 'rejected'],
            'approved' => ['approved', 'rejected', 'completed'],
            'rejected' => ['rejected'],
            'completed' => ['completed'],
        ];
        if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            $conn->rollback();
            throw new InvalidArgumentException(
                "A {$currentStatus} return request cannot be changed to {$newStatus}."
            );
        }

        $stmt = $conn->prepare('UPDATE order_returns SET status = ?, admin_notes = ? WHERE id = ?');
        $stmt->bind_param('ssi', $newStatus, $adminNotes, $returnId);
        $success = $stmt->execute();
        $affectedRows = $stmt->affected_rows;
        $stmt->close();
        if (!$success) {
            throw new RuntimeException('Failed to update the return request.');
        }
        if ($affectedRows !== 1 && $currentStatus === $newStatus) {
            $affectedRows = 1;
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    if ($success) {
        // Log action in admin_audit_logs if available
        $auditRes = $conn->query("SHOW TABLES LIKE 'admin_audit_logs'");
        if ($auditRes && $auditRes->num_rows === 1) {
            $action = 'return_' . $newStatus;
            $details = "Updated return request #$returnId status to '$newStatus'. Notes: $adminNotes";
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $entityType = 'return_request';
            $stmtAudit = $conn->prepare(
                'INSERT INTO admin_audit_logs (admin_username, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmtAudit->bind_param('sssiss', $adminUsername, $action, $entityType, $returnId, $details, $ip);
            $stmtAudit->execute();
            $stmtAudit->close();
        }

        // Notify customer about their return/replacement status update
        $notifRes = $conn->query("SHOW TABLES LIKE 'store_activity_notifications'");
        if ($notifRes instanceof mysqli_result && $notifRes->num_rows === 1) {
            $stmtF = $conn->prepare("SELECT user_id, order_id, request_type FROM order_returns WHERE id = ?");
            if ($stmtF) {
                $stmtF->bind_param('i', $returnId);
                $stmtF->execute();
                $retRow = $stmtF->get_result()->fetch_assoc();
                $stmtF->close();
                if ($retRow) {
                    $custUserId = (int) $retRow['user_id'];
                    $reqOrderId = (int) $retRow['order_id'];
                    $reqType = $retRow['request_type'] === 'replacement' ? 'Replacement' : 'Return';
                    $statusLabel = ucfirst($newStatus);
                    $eventKey = md5('ret_status_' . $returnId . '_' . $newStatus . '_' . time());
                    $title = "$reqType Request #$returnId $statusLabel";
                    $msg = "Your $reqType request for Order #$reqOrderId is now '$statusLabel'." . ($adminNotes !== '' ? " Note: $adminNotes" : '');
                    $target = "returns.php#ret-" . $returnId;
                    $stmtC = $conn->prepare(
                        "INSERT INTO store_activity_notifications (recipient_type, recipient_id, event_key, event_type, entity_id, title, message, target_url, created_at)
                         VALUES ('customer', ?, ?, 'order_status', ?, ?, ?, ?, NOW())"
                    );
                    if ($stmtC) {
                        $stmtC->bind_param('isisss', $custUserId, $eventKey, $reqOrderId, $title, $msg, $target);
                        $stmtC->execute();
                        $stmtC->close();
                    }
                }
            }
        }
    }

    return $success;
}

/**
 * Retrieve all delivered orders for a user that are currently eligible for return/replacement.
 */
function getEligibleOrdersForUser(mysqli $conn, int $userId): array
{
    if (!returnsSchemaAvailable($conn) || $userId <= 0) {
        return [];
    }

    $stmt = $conn->prepare(
        "SELECT o.id, o.order_id, o.total_price, o.quantity, o.order_date, o.fulfillment_status,
                COALESCE(o.product_name_snapshot, s.name, p.name, 'Organic Product') AS product_name
         FROM orders o
         LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
         LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
         LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
         WHERE o.user_id = ? 
           AND o.customer_deleted_at IS NULL 
           AND LOWER(o.fulfillment_status) IN ('delivered', 'completed')
         ORDER BY o.order_date DESC, o.id DESC"
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $groups = [];
    foreach ($rows as $row) {
        $gid = (int) $row['order_id'] > 0 ? (int) $row['order_id'] : (int) $row['id'];
        if (!isset($groups[$gid])) {
            $groups[$gid] = [
                'order_id' => $gid,
                'order_date' => $row['order_date'],
                'items' => [],
                'total_amount' => 0.0,
            ];
        }
        $groups[$gid]['items'][] = $row['product_name'] . ' (x' . (int) $row['quantity'] . ')';
        $groups[$gid]['total_amount'] += (float) $row['total_price'] * (int) $row['quantity'];
    }

    $eligibleList = [];
    foreach ($groups as $gid => $groupData) {
        $check = canOrderBeReturned($conn, $userId, $gid);
        if ($check['eligible']) {
            $groupData['items_summary'] = implode(', ', $groupData['items']);
            $eligibleList[] = $groupData;
        }
    }

    return $eligibleList;
}
