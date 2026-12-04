<?php

declare(strict_types=1);

function orderPaymentGroupStatus(array $group): array
{
    if ($group === []) {
        return ['consistent' => false, 'status' => null];
    }

    $firstStatus = $group[0]['payment_status'];
    foreach ($group as $line) {
        if ($line['payment_status'] !== $firstStatus) {
            return ['consistent' => false, 'status' => null];
        }
    }

    return ['consistent' => true, 'status' => $firstStatus];
}

function orderPaymentGroupCanConfirmCodCollected(array $group): bool
{
    if ($group === [] || !orderPaymentGroupStatus($group)['consistent']) {
        return false;
    }

    foreach ($group as $line) {
        if (
            $line['payment_status'] !== 'pending' ||
            $line['payment_method'] !== 'cod' ||
            $line['fulfillment_status'] !== 'delivered'
        ) {
            return false;
        }
    }

    return true;
}

function confirmCodPaymentGroup(mysqli $conn, array $group, string $adminEmail): bool
{
    if (
        !orderPaymentGroupCanConfirmCodCollected($group) ||
        filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        return false;
    }

    $representative = $group[0];
    if ((int) $representative['order_id'] === 0) {
        $statement = $conn->prepare(
            "UPDATE orders SET payment_status = 'completed'
             WHERE id = ? AND payment_method = 'cod'
               AND payment_status = 'pending' AND fulfillment_status = 'delivered'"
        );
        $lineId = (int) $representative['id'];
        $statement->bind_param('i', $lineId);
    } else {
        $userId = (int) $representative['user_id'];
        $groupId = (int) $representative['order_id'];
        $statement = $conn->prepare(
            "UPDATE orders SET payment_status = 'completed'
             WHERE user_id = ? AND order_id = ? AND payment_method = 'cod'
               AND payment_status = 'pending' AND fulfillment_status = 'delivered'"
        );
        $statement->bind_param('ii', $userId, $groupId);
    }

    $statement->execute();
    $updatedCount = $statement->affected_rows;
    $statement->close();

    if ($updatedCount !== count($group)) {
        return false;
    }

    $collectionStatement = $conn->prepare(
        'INSERT INTO cod_collection_events (order_line_id, amount, recorded_by)
         VALUES (?, ?, ?)'
    );
    foreach ($group as $line) {
        $lineId = (int) $line['id'];
        $amount = number_format((float) $line['total_price'] * (int) $line['quantity'], 2, '.', '');
        if ((float) $amount <= 0) {
            throw new RuntimeException('A COD order line has an invalid collection amount.');
        }
        $collectionStatement->bind_param('iss', $lineId, $amount, $adminEmail);
        $collectionStatement->execute();
    }
    $collectionStatement->close();

    return true;
}
