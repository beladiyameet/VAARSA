<?php

declare(strict_types=1);

const ORDER_FULFILLMENT_STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

function orderFulfillmentSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    $result = $conn->query("SHOW COLUMNS FROM orders LIKE 'fulfillment_status'");
    $available = $result->num_rows === 1;

    return $available;
}

function orderFulfillmentNextStatuses(?string $currentStatus): array
{
    if ($currentStatus === null) {
        return ORDER_FULFILLMENT_STATUSES;
    }

    return match ($currentStatus) {
        'pending' => ['processing', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered', 'cancelled' => [],
        default => [],
    };
}

function orderFulfillmentStatusLabel(?string $status): string
{
    return $status === null ? 'Not recorded' : ucfirst($status);
}

function lockOrderFulfillmentGroup(mysqli $conn, int $orderLineId, ?int $requiredUserId = null): ?array
{
    $statement = $requiredUserId === null
        ? $conn->prepare(
            'SELECT id, user_id, order_id, product_id, unified_product_id, payment_method, payment_status, fulfillment_status,
                    total_price, quantity, customer_deleted_at
             FROM orders WHERE id = ? FOR UPDATE'
        )
        : $conn->prepare(
            'SELECT id, user_id, order_id, product_id, unified_product_id, payment_method, payment_status, fulfillment_status,
                    total_price, quantity, customer_deleted_at
             FROM orders WHERE id = ? AND user_id = ? AND customer_deleted_at IS NULL FOR UPDATE'
        );
    if ($requiredUserId === null) {
        $statement->bind_param('i', $orderLineId);
    } else {
        $statement->bind_param('ii', $orderLineId, $requiredUserId);
    }
    $statement->execute();
    $selectedLine = $statement->get_result()->fetch_assoc();
    $statement->close();
    if ($selectedLine === null) {
        return null;
    }

    if ((int) $selectedLine['order_id'] === 0) {
        return [$selectedLine];
    }

    $groupStatement = $conn->prepare(
        'SELECT id, user_id, order_id, product_id, unified_product_id, payment_method, payment_status, fulfillment_status,
                total_price, quantity, customer_deleted_at
         FROM orders WHERE user_id = ? AND order_id = ? ORDER BY id FOR UPDATE'
    );
    $userId = (int) $selectedLine['user_id'];
    $groupId = (int) $selectedLine['order_id'];
    $groupStatement->bind_param('ii', $userId, $groupId);
    $groupStatement->execute();
    $group = $groupStatement->get_result()->fetch_all(MYSQLI_ASSOC);
    $groupStatement->close();

    return $group;
}

function orderFulfillmentGroupStatus(array $group): array
{
    if ($group === []) {
        return ['consistent' => false, 'status' => null];
    }

    $firstStatus = $group[0]['fulfillment_status'];
    foreach ($group as $line) {
        if ($line['fulfillment_status'] !== $firstStatus) {
            return ['consistent' => false, 'status' => null];
        }
    }

    return ['consistent' => true, 'status' => $firstStatus];
}

function updateOrderFulfillmentGroup(mysqli $conn, array $group, string $newStatus): bool
{
    if ($group === []) {
        return false;
    }

    $representative = $group[0];
    $currentStatus = $representative['fulfillment_status'];
    if ((int) $representative['order_id'] === 0) {
        $statement = $currentStatus === null
            ? $conn->prepare('UPDATE orders SET fulfillment_status = ? WHERE id = ? AND fulfillment_status IS NULL')
            : $conn->prepare('UPDATE orders SET fulfillment_status = ? WHERE id = ? AND fulfillment_status = ?');
        $lineId = (int) $representative['id'];
        if ($currentStatus === null) {
            $statement->bind_param('si', $newStatus, $lineId);
        } else {
            $statement->bind_param('sis', $newStatus, $lineId, $currentStatus);
        }
    } else {
        $userId = (int) $representative['user_id'];
        $groupId = (int) $representative['order_id'];
        $statement = $currentStatus === null
            ? $conn->prepare(
                'UPDATE orders SET fulfillment_status = ? WHERE user_id = ? AND order_id = ? AND fulfillment_status IS NULL'
            )
            : $conn->prepare(
                'UPDATE orders SET fulfillment_status = ? WHERE user_id = ? AND order_id = ? AND fulfillment_status = ?'
            );
        if ($currentStatus === null) {
            $statement->bind_param('sii', $newStatus, $userId, $groupId);
        } else {
            $statement->bind_param('siis', $newStatus, $userId, $groupId, $currentStatus);
        }
    }

    $statement->execute();
    $updatedCount = $statement->affected_rows;
    $statement->close();

    return $updatedCount === count($group);
}
