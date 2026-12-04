<?php

declare(strict_types=1);

function adminReportingSchemaAvailable(mysqli $conn): bool
{
    foreach ([
        'cod_collection_events',
        'order_refund_entries',
        'order_line_cost_snapshots',
        'order_cost_adjustments',
        'order_fee_entries',
    ] as $table) {
        $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        if ($result->num_rows !== 1) {
            return false;
        }
    }

    return true;
}

function adminReportingDate($value): ?string
{
    if (!is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        !$date ||
        ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    return $value;
}

function adminReportingMoney($value, bool $allowZero = false, bool $allowNegative = false): ?string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }

    $value = trim((string) $value);
    $pattern = $allowNegative
        ? '/\A-?(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/'
        : '/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/';
    if (preg_match($pattern, $value) !== 1) {
        return null;
    }

    $normalized = number_format((float) $value, 2, '.', '');
    if (!$allowZero && abs((float) $normalized) <= 0) {
        return null;
    }

    return $normalized;
}

function adminReportingCsvCell($value): string
{
    $cell = (string) ($value ?? '');

    return preg_match('/\A[\x00-\x20]*[=+\-@]/', $cell) === 1 ? "'" . $cell : $cell;
}

function adminReportingRunTransaction(mysqli $conn, callable $operation): void
{
    $ownsTransaction = (int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] === 0;
    if ($ownsTransaction) {
        $conn->begin_transaction();
    }
    try {
        $operation();
        if ($ownsTransaction) {
            $conn->commit();
        }
    } catch (Throwable $error) {
        if ($ownsTransaction) {
            $conn->rollback();
        }
        throw $error;
    }
}

function adminReportingLockOrderLine(mysqli $conn, int $lineId): array
{
    $statement = $conn->prepare(
        'SELECT id, payment_method, payment_status, total_price, quantity
         FROM orders WHERE id = ? FOR UPDATE'
    );
    $statement->bind_param('i', $lineId);
    $statement->execute();
    $line = $statement->get_result()->fetch_assoc();
    $statement->close();

    if ($line === null) {
        throw new InvalidArgumentException('The selected order line was not found.');
    }

    return $line;
}

function adminReportingRequireCompletedCod(array $line): void
{
    if ($line['payment_method'] !== 'cod' || $line['payment_status'] !== 'completed') {
        throw new InvalidArgumentException('Only payment-completed COD lines can be recorded in the refund or cost ledger.');
    }
}

function adminReportingRecordRefund(
    mysqli $conn,
    int $lineId,
    string $amount,
    string $date,
    string $reason,
    string $adminEmail
): void {
    adminReportingRunTransaction($conn, static function () use ($conn, $lineId, $amount, $date, $reason, $adminEmail): void {
        $line = adminReportingLockOrderLine($conn, $lineId);
        adminReportingRequireCompletedCod($line);

        $statement = $conn->prepare(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'refund' THEN amount ELSE -amount END), 0)
             FROM order_refund_entries WHERE order_line_id = ?"
        );
        $statement->bind_param('i', $lineId);
        $statement->execute();
        $alreadyRefunded = (float) $statement->get_result()->fetch_row()[0];
        $statement->close();
        if ($alreadyRefunded + (float) $amount > (float) $line['total_price'] * (int) $line['quantity'] + 0.001) {
            throw new InvalidArgumentException('The refund exceeds the unrefunded amount for this order line.');
        }

        $statement = $conn->prepare(
            "INSERT INTO order_refund_entries (order_line_id, entry_type, amount, refunded_at, reason, recorded_by)
             VALUES (?, 'refund', ?, ?, ?, ?)"
        );
        $statement->bind_param('issss', $lineId, $amount, $date, $reason, $adminEmail);
        $statement->execute();
        $statement->close();
    });
}

function adminReportingReverseRefund(
    mysqli $conn,
    int $entryId,
    string $amount,
    string $date,
    string $reason,
    string $adminEmail
): void {
    adminReportingRunTransaction($conn, static function () use ($conn, $entryId, $amount, $date, $reason, $adminEmail): void {
        $statement = $conn->prepare(
            "SELECT order_line_id, amount FROM order_refund_entries
             WHERE id = ? AND entry_type = 'refund' FOR UPDATE"
        );
        $statement->bind_param('i', $entryId);
        $statement->execute();
        $refund = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($refund === null) {
            throw new InvalidArgumentException('The original refund entry was not found.');
        }

        $statement = $conn->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM order_refund_entries
             WHERE reverses_entry_id = ? AND entry_type = 'reversal'"
        );
        $statement->bind_param('i', $entryId);
        $statement->execute();
        $reversed = (float) $statement->get_result()->fetch_row()[0];
        $statement->close();
        if ($reversed + (float) $amount > (float) $refund['amount'] + 0.001) {
            throw new InvalidArgumentException('The reversal exceeds the remaining amount of the original refund.');
        }

        $lineId = (int) $refund['order_line_id'];
        $statement = $conn->prepare(
            "INSERT INTO order_refund_entries
             (order_line_id, entry_type, reverses_entry_id, amount, refunded_at, reason, recorded_by)
             VALUES (?, 'reversal', ?, ?, ?, ?, ?)"
        );
        $statement->bind_param('iidsss', $lineId, $entryId, $amount, $date, $reason, $adminEmail);
        $statement->execute();
        $statement->close();
    });
}

function adminReportingRecordCostSnapshot(
    mysqli $conn,
    int $lineId,
    string $unitCost,
    string $adminEmail
): void {
    adminReportingRunTransaction($conn, static function () use ($conn, $lineId, $unitCost, $adminEmail): void {
        $line = adminReportingLockOrderLine($conn, $lineId);
        adminReportingRequireCompletedCod($line);
        $statement = $conn->prepare('SELECT id FROM order_line_cost_snapshots WHERE order_line_id = ? FOR UPDATE');
        $statement->bind_param('i', $lineId);
        $statement->execute();
        $exists = $statement->get_result()->fetch_row() !== null;
        $statement->close();
        if ($exists) {
            throw new InvalidArgumentException('A cost snapshot already exists. Use an adjustment entry to correct it.');
        }

        $statement = $conn->prepare(
            'INSERT INTO order_line_cost_snapshots (order_line_id, unit_cost, recorded_by) VALUES (?, ?, ?)'
        );
        $statement->bind_param('iss', $lineId, $unitCost, $adminEmail);
        $statement->execute();
        $statement->close();
    });
}

function adminReportingAdjustCost(
    mysqli $conn,
    int $lineId,
    string $unitCostDelta,
    string $reason,
    string $adminEmail
): void {
    adminReportingRunTransaction($conn, static function () use ($conn, $lineId, $unitCostDelta, $reason, $adminEmail): void {
        $line = adminReportingLockOrderLine($conn, $lineId);
        adminReportingRequireCompletedCod($line);
        $statement = $conn->prepare(
            'SELECT id, unit_cost FROM order_line_cost_snapshots WHERE order_line_id = ? FOR UPDATE'
        );
        $statement->bind_param('i', $lineId);
        $statement->execute();
        $snapshot = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($snapshot === null) {
            throw new InvalidArgumentException('Record the initial cost snapshot before adding an adjustment.');
        }

        $statement = $conn->prepare('SELECT COALESCE(SUM(unit_cost_delta), 0) FROM order_cost_adjustments WHERE order_line_id = ?');
        $statement->bind_param('i', $lineId);
        $statement->execute();
        $existingDelta = (float) $statement->get_result()->fetch_row()[0];
        $statement->close();
        if ((float) $snapshot['unit_cost'] + $existingDelta + (float) $unitCostDelta < -0.001) {
            throw new InvalidArgumentException('The adjustment would make the recorded unit cost negative.');
        }

        $statement = $conn->prepare(
            'INSERT INTO order_cost_adjustments (order_line_id, unit_cost_delta, reason, recorded_by)
             VALUES (?, ?, ?, ?)'
        );
        $statement->bind_param('isss', $lineId, $unitCostDelta, $reason, $adminEmail);
        $statement->execute();
        $statement->close();
    });
}

function adminReportingRecordFee(
    mysqli $conn,
    ?int $lineId,
    string $amount,
    string $date,
    string $description,
    string $adminEmail
): void {
    adminReportingRunTransaction($conn, static function () use ($conn, $lineId, $amount, $date, $description, $adminEmail): void {
        if ($lineId !== null) {
            adminReportingLockOrderLine($conn, $lineId);
        }
        $statement = $conn->prepare(
            "INSERT INTO order_fee_entries (order_line_id, entry_type, amount, fee_date, description, recorded_by)
             VALUES (?, 'fee', ?, ?, ?, ?)"
        );
        $statement->bind_param('issss', $lineId, $amount, $date, $description, $adminEmail);
        $statement->execute();
        $statement->close();
    });
}

function adminReportingReverseFee(
    mysqli $conn,
    int $entryId,
    string $amount,
    string $date,
    string $description,
    string $adminEmail
): void {
    adminReportingRunTransaction($conn, static function () use ($conn, $entryId, $amount, $date, $description, $adminEmail): void {
        $statement = $conn->prepare(
            "SELECT order_line_id, amount FROM order_fee_entries WHERE id = ? AND entry_type = 'fee' FOR UPDATE"
        );
        $statement->bind_param('i', $entryId);
        $statement->execute();
        $fee = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($fee === null) {
            throw new InvalidArgumentException('The original fee entry was not found.');
        }
        $statement = $conn->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM order_fee_entries
             WHERE reverses_entry_id = ? AND entry_type = 'reversal'"
        );
        $statement->bind_param('i', $entryId);
        $statement->execute();
        $reversed = (float) $statement->get_result()->fetch_row()[0];
        $statement->close();
        if ($reversed + (float) $amount > (float) $fee['amount'] + 0.001) {
            throw new InvalidArgumentException('The reversal exceeds the remaining amount of the original fee.');
        }

        $lineId = $fee['order_line_id'] === null ? null : (int) $fee['order_line_id'];
        $statement = $conn->prepare(
            "INSERT INTO order_fee_entries
             (order_line_id, entry_type, reverses_entry_id, amount, fee_date, description, recorded_by)
             VALUES (?, 'reversal', ?, ?, ?, ?, ?)"
        );
        $statement->bind_param('iidsss', $lineId, $entryId, $amount, $date, $description, $adminEmail);
        $statement->execute();
        $statement->close();
    });
}
