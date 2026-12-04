<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/admin_reporting.php';

if ($conn->query('SELECT DATABASE()')->fetch_row()[0] !== 'o_product_task4_restore_20261022') {
    throw new RuntimeException('Refusing to run: select the isolated Phase 4 staging database.');
}
if (!adminReportingSchemaAvailable($conn)) {
    throw new RuntimeException('The isolated database is missing the accounting-reporting schema.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};
$closeEnough = static fn(float $left, float $right): bool => abs($left - $right) < 0.01;
$count = static function (string $table) use ($conn): int {
    return (int) $conn->query('SELECT COUNT(*) FROM `' . $table . '`')->fetch_row()[0];
};

$tables = [
    'users',
    'orders',
    'cod',
    'cod_collection_events',
    'order_refund_entries',
    'order_fee_entries',
    'order_line_cost_snapshots',
    'order_cost_adjustments',
];
$baseline = [];
foreach ($tables as $table) {
    $baseline[$table] = $count($table);
}

$joinedOrders = $conn->query(
    'SELECT o.id, o.user_id, u.id AS joined_user_id, c.user_id AS cod_user_id, c.order_id AS cod_order_id
     FROM orders o
     LEFT JOIN users u ON u.id = o.user_id
     LEFT JOIN cod c ON c.order_id = o.id AND c.user_id = o.user_id
     ORDER BY o.id'
)->fetch_all(MYSQLI_ASSOC);
$assert(count($joinedOrders) === $baseline['orders'], 'customer and COD joins preserve exactly one row per order line');
$customerOwnershipValid = true;
$codOwnershipValid = true;
foreach ($joinedOrders as $row) {
    $customerOwnershipValid = $customerOwnershipValid &&
        (int) $row['joined_user_id'] === (int) $row['user_id'];
    if ($row['cod_order_id'] !== null) {
        $codOwnershipValid = $codOwnershipValid &&
            (int) $row['cod_order_id'] === (int) $row['id'] &&
            (int) $row['cod_user_id'] === (int) $row['user_id'];
    }
}
$assert($customerOwnershipValid, 'order account join matches the owning customer');
$assert($codOwnershipValid, 'delivery details match the exact order line and customer');

$orderRows = $conn->query('SELECT id, order_id, user_id, total_price, quantity FROM orders')->fetch_all(MYSQLI_ASSOC);
$checkoutKeys = [];
$orderValue = 0.0;
foreach ($orderRows as $row) {
    $key = (int) $row['order_id'] > 0
        ? 'order:' . (int) $row['user_id'] . ':' . (int) $row['order_id']
        : 'line:' . (int) $row['id'];
    $checkoutKeys[$key] = true;
    $orderValue += (float) $row['total_price'] * (int) $row['quantity'];
}
$orderSummary = $conn->query(
    "SELECT COUNT(*) AS line_count,
            COUNT(DISTINCT CASE WHEN order_id > 0 THEN CONCAT('order:', user_id, ':', order_id) ELSE CONCAT('line:', id) END) AS checkout_count,
            COALESCE(SUM(total_price * quantity), 0) AS order_value
     FROM orders"
)->fetch_assoc();
$assert((int) $orderSummary['line_count'] === count($orderRows), 'orders report line count includes every order line');
$assert((int) $orderSummary['checkout_count'] === count($checkoutKeys), 'orders report groups checkouts by customer and checkout ID');
$assert($closeEnough((float) $orderSummary['order_value'], $orderValue), 'orders report order value equals unit price times quantity');

$collectionRows = $conn->query(
    'SELECT c.amount, o.quantity, cs.id AS cost_snapshot_id, cs.unit_cost,
            COALESCE(ca.unit_cost_delta, 0) AS unit_cost_delta
     FROM cod_collection_events c
     JOIN orders o ON o.id = c.order_line_id
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     LEFT JOIN (
         SELECT order_line_id, SUM(unit_cost_delta) AS unit_cost_delta
         FROM order_cost_adjustments GROUP BY order_line_id
     ) ca ON ca.order_line_id = o.id'
)->fetch_all(MYSQLI_ASSOC);
$collectionCount = count($collectionRows);
$collectionValue = 0.0;
$linesWithoutCost = 0;
$costOfGoods = 0.0;
foreach ($collectionRows as $row) {
    $collectionValue += (float) $row['amount'];
    if ($row['cost_snapshot_id'] === null) {
        $linesWithoutCost++;
    } else {
        $costOfGoods += ((float) $row['unit_cost'] + (float) $row['unit_cost_delta']) * (int) $row['quantity'];
    }
}
$collectionSummary = $conn->query(
    "SELECT COUNT(*) AS event_count, COALESCE(SUM(c.amount), 0) AS collected_value,
            COALESCE(SUM(cs.id IS NULL), 0) AS lines_without_cost,
            COALESCE(SUM(CASE WHEN cs.id IS NULL THEN 0 ELSE (cs.unit_cost + COALESCE(ca.unit_cost_delta, 0)) * o.quantity END), 0) AS cost_of_goods
     FROM cod_collection_events c JOIN orders o ON o.id = c.order_line_id
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     LEFT JOIN (
          SELECT order_line_id, SUM(unit_cost_delta) AS unit_cost_delta
          FROM order_cost_adjustments GROUP BY order_line_id
     ) ca ON ca.order_line_id = o.id"
)->fetch_assoc();
$assert((int) $collectionSummary['event_count'] === $collectionCount, 'collection report counts one event per recorded line');
$assert($closeEnough((float) $collectionSummary['collected_value'], $collectionValue), 'collection report sums recorded event amounts');
$assert((int) $collectionSummary['lines_without_cost'] === $linesWithoutCost, 'contribution completeness identifies collected lines without cost snapshots');
$assert($closeEnough((float) $collectionSummary['cost_of_goods'], $costOfGoods), 'contribution cost uses cost snapshot plus adjustments times quantity');

$refundRows = $conn->query('SELECT entry_type, amount FROM order_refund_entries')->fetch_all(MYSQLI_ASSOC);
$refundValue = 0.0;
foreach ($refundRows as $row) {
    $refundValue += ($row['entry_type'] === 'refund' ? 1 : -1) * (float) $row['amount'];
}
$refundSummary = $conn->query(
    "SELECT COUNT(*) AS entry_count,
            COALESCE(SUM(CASE WHEN entry_type = 'refund' THEN amount ELSE -amount END), 0) AS refund_value
     FROM order_refund_entries"
)->fetch_assoc();
$assert((int) $refundSummary['entry_count'] === count($refundRows), 'refund report counts refund and reversal entries');
$assert($closeEnough((float) $refundSummary['refund_value'], $refundValue), 'refund report applies reversals as negative amounts');

$feeRows = $conn->query('SELECT entry_type, amount FROM order_fee_entries')->fetch_all(MYSQLI_ASSOC);
$feeValue = 0.0;
foreach ($feeRows as $row) {
    $feeValue += ($row['entry_type'] === 'fee' ? 1 : -1) * (float) $row['amount'];
}
$feeSummary = $conn->query(
    "SELECT COUNT(*) AS entry_count,
            COALESCE(SUM(CASE WHEN entry_type = 'fee' THEN amount ELSE -amount END), 0) AS fee_value
     FROM order_fee_entries"
)->fetch_assoc();
$assert((int) $feeSummary['entry_count'] === count($feeRows), 'fee report counts fee and reversal entries');
$assert($closeEnough((float) $feeSummary['fee_value'], $feeValue), 'fee report applies reversals as negative amounts');

$costRows = $conn->query(
    'SELECT o.quantity, cs.unit_cost AS amount
     FROM order_line_cost_snapshots cs JOIN orders o ON o.id = cs.order_line_id
     UNION ALL
     SELECT o.quantity, a.unit_cost_delta AS amount
     FROM order_cost_adjustments a JOIN orders o ON o.id = a.order_line_id'
)->fetch_all(MYSQLI_ASSOC);
$recordedCostValue = array_reduce(
    $costRows,
    static fn(float $sum, array $row): float => $sum + (float) $row['amount'] * (int) $row['quantity'],
    0.0
);
$costSummary = $conn->query(
    'SELECT COALESCE(SUM(cost_value), 0) AS cost_value FROM (
         SELECT cs.unit_cost * o.quantity AS cost_value
         FROM order_line_cost_snapshots cs JOIN orders o ON o.id = cs.order_line_id
         UNION ALL
         SELECT a.unit_cost_delta * o.quantity
         FROM order_cost_adjustments a JOIN orders o ON o.id = a.order_line_id
     ) AS cost_entries'
)->fetch_assoc();
$assert($closeEnough((float) $costSummary['cost_value'], $recordedCostValue), 'cost ledger report applies signed unit entries to each order-line quantity');

$expectedContribution = $collectionValue - $refundValue - $feeValue - $costOfGoods;
$reportedContribution = (float) $collectionSummary['collected_value']
    - (float) $refundSummary['refund_value']
    - (float) $feeSummary['fee_value']
    - (float) $collectionSummary['cost_of_goods'];
$assert($closeEnough($reportedContribution, $expectedContribution), 'estimated contribution matches its recorded-event components');

$testLine = $conn->query(
    "SELECT o.id, o.total_price, o.quantity
     FROM orders o
     LEFT JOIN cod_collection_events c ON c.order_line_id = o.id
     LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
     WHERE o.payment_method = 'cod' AND o.payment_status = 'completed'
       AND c.id IS NULL AND cs.id IS NULL
     ORDER BY o.id
     LIMIT 1"
)->fetch_assoc();
$assert($testLine !== null, 'isolated staging has a completed COD line available for rollback-only ledger checks');

$conn->begin_transaction();
try {
    $testLineId = (int) $testLine['id'];
    $testQuantity = (int) $testLine['quantity'];
    $testDate = (string) $conn->query('SELECT CURDATE()')->fetch_row()[0];
    $testCollection = number_format((float) $testLine['total_price'] * $testQuantity, 2, '.', '');
    $testActor = 'phase4-report-test@example.invalid';
    $testReason = 'Rollback-only Phase 4 report test';

    $insertCollection = $conn->prepare(
        'INSERT INTO cod_collection_events (order_line_id, amount, collected_at, recorded_by)
         VALUES (?, ?, CONCAT(?, \' 12:00:00\'), ?)'
    );
    $insertCollection->bind_param('isss', $testLineId, $testCollection, $testDate, $testActor);
    $insertCollection->execute();
    $insertCollection->close();

    $unitCost = '5.00';
    $insertSnapshot = $conn->prepare(
        'INSERT INTO order_line_cost_snapshots (order_line_id, unit_cost, recorded_by) VALUES (?, ?, ?)'
    );
    $insertSnapshot->bind_param('iss', $testLineId, $unitCost, $testActor);
    $insertSnapshot->execute();
    $insertSnapshot->close();

    $costDelta = '-1.00';
    $insertCostAdjustment = $conn->prepare(
        'INSERT INTO order_cost_adjustments (order_line_id, unit_cost_delta, reason, recorded_by)
         VALUES (?, ?, ?, ?)'
    );
    $insertCostAdjustment->bind_param('isss', $testLineId, $costDelta, $testReason, $testActor);
    $insertCostAdjustment->execute();
    $insertCostAdjustment->close();

    $refundAmount = '3.00';
    $insertRefund = $conn->prepare(
        "INSERT INTO order_refund_entries (order_line_id, entry_type, amount, refunded_at, reason, recorded_by)
         VALUES (?, 'refund', ?, ?, ?, ?)"
    );
    $insertRefund->bind_param('issss', $testLineId, $refundAmount, $testDate, $testReason, $testActor);
    $insertRefund->execute();
    $refundEntryId = (int) $conn->insert_id;
    $insertRefund->close();

    $refundReversalAmount = '1.00';
    $insertRefundReversal = $conn->prepare(
        "INSERT INTO order_refund_entries
         (order_line_id, entry_type, reverses_entry_id, amount, refunded_at, reason, recorded_by)
         VALUES (?, 'reversal', ?, ?, ?, ?, ?)"
    );
    $insertRefundReversal->bind_param(
        'iissss',
        $testLineId,
        $refundEntryId,
        $refundReversalAmount,
        $testDate,
        $testReason,
        $testActor
    );
    $insertRefundReversal->execute();
    $insertRefundReversal->close();

    $feeAmount = '2.00';
    $insertFee = $conn->prepare(
        "INSERT INTO order_fee_entries (order_line_id, entry_type, amount, fee_date, description, recorded_by)
         VALUES (?, 'fee', ?, ?, ?, ?)"
    );
    $insertFee->bind_param('issss', $testLineId, $feeAmount, $testDate, $testReason, $testActor);
    $insertFee->execute();
    $feeEntryId = (int) $conn->insert_id;
    $insertFee->close();

    $feeReversalAmount = '0.50';
    $insertFeeReversal = $conn->prepare(
        "INSERT INTO order_fee_entries
         (order_line_id, entry_type, reverses_entry_id, amount, fee_date, description, recorded_by)
         VALUES (?, 'reversal', ?, ?, ?, ?, ?)"
    );
    $insertFeeReversal->bind_param(
        'iissss',
        $testLineId,
        $feeEntryId,
        $feeReversalAmount,
        $testDate,
        $testReason,
        $testActor
    );
    $insertFeeReversal->execute();
    $insertFeeReversal->close();

    $periodCollection = $conn->prepare(
        "SELECT COUNT(*) AS event_count, COALESCE(SUM(c.amount), 0) AS collected_value,
                COALESCE(SUM(cs.id IS NULL), 0) AS lines_without_cost,
                COALESCE(SUM(CASE WHEN cs.id IS NULL THEN 0 ELSE (cs.unit_cost + COALESCE(ca.unit_cost_delta, 0)) * o.quantity END), 0) AS cost_of_goods
         FROM cod_collection_events c JOIN orders o ON o.id = c.order_line_id
         LEFT JOIN order_line_cost_snapshots cs ON cs.order_line_id = o.id
         LEFT JOIN (
              SELECT order_line_id, SUM(unit_cost_delta) AS unit_cost_delta
              FROM order_cost_adjustments GROUP BY order_line_id
         ) ca ON ca.order_line_id = o.id
         WHERE c.collected_at >= CONCAT(?, ' 00:00:00') AND c.collected_at < DATE_ADD(?, INTERVAL 1 DAY)"
    );
    $periodCollection->bind_param('ss', $testDate, $testDate);
    $periodCollection->execute();
    $periodCollectionSummary = $periodCollection->get_result()->fetch_assoc();
    $periodCollection->close();

    $periodRefund = $conn->prepare(
        "SELECT COUNT(*) AS entry_count,
                COALESCE(SUM(CASE WHEN entry_type = 'refund' THEN amount ELSE -amount END), 0) AS refund_value
         FROM order_refund_entries WHERE refunded_at BETWEEN ? AND ?"
    );
    $periodRefund->bind_param('ss', $testDate, $testDate);
    $periodRefund->execute();
    $periodRefundSummary = $periodRefund->get_result()->fetch_assoc();
    $periodRefund->close();

    $periodFee = $conn->prepare(
        "SELECT COUNT(*) AS entry_count,
                COALESCE(SUM(CASE WHEN entry_type = 'fee' THEN amount ELSE -amount END), 0) AS fee_value
         FROM order_fee_entries WHERE fee_date BETWEEN ? AND ?"
    );
    $periodFee->bind_param('ss', $testDate, $testDate);
    $periodFee->execute();
    $periodFeeSummary = $periodFee->get_result()->fetch_assoc();
    $periodFee->close();

    $periodCost = $conn->prepare(
        'SELECT COALESCE(SUM(cost_value), 0) AS cost_value FROM (
             SELECT cs.unit_cost * o.quantity AS cost_value
             FROM order_line_cost_snapshots cs JOIN orders o ON o.id = cs.order_line_id
             WHERE cs.recorded_at >= CONCAT(?, \' 00:00:00\') AND cs.recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
             UNION ALL
             SELECT a.unit_cost_delta * o.quantity
             FROM order_cost_adjustments a JOIN orders o ON o.id = a.order_line_id
             WHERE a.recorded_at >= CONCAT(?, \' 00:00:00\') AND a.recorded_at < DATE_ADD(?, INTERVAL 1 DAY)
         ) AS cost_entries'
    );
    $periodCost->bind_param('ssss', $testDate, $testDate, $testDate, $testDate);
    $periodCost->execute();
    $periodCostSummary = $periodCost->get_result()->fetch_assoc();
    $periodCost->close();

    $expectedUnitCost = (float) $unitCost + (float) $costDelta;
    $expectedCost = $expectedUnitCost * $testQuantity;
    $expectedContribution = (float) $testCollection - 2.0 - 1.5 - $expectedCost;
    $actualContribution = (float) $periodCollectionSummary['collected_value']
        - (float) $periodRefundSummary['refund_value']
        - (float) $periodFeeSummary['fee_value']
        - (float) $periodCollectionSummary['cost_of_goods'];

    $assert((int) $periodCollectionSummary['event_count'] === 1, 'date-filtered collection summary counts the synthetic event');
    $assert($closeEnough((float) $periodCollectionSummary['collected_value'], (float) $testCollection), 'date-filtered collection summary uses the event timestamp');
    $assert((int) $periodCollectionSummary['lines_without_cost'] === 0, 'cost snapshot marks the collected line complete');
    $assert($closeEnough((float) $periodCollectionSummary['cost_of_goods'], $expectedCost), 'cost adjustments affect collected-line contribution');
    $assert((int) $periodRefundSummary['entry_count'] === 2, 'date-filtered refund summary includes the refund and its reversal');
    $assert($closeEnough((float) $periodRefundSummary['refund_value'], 2.0), 'refund reversal is subtracted from net refunds');
    $assert((int) $periodFeeSummary['entry_count'] === 2, 'date-filtered fee summary includes the fee and its reversal');
    $assert($closeEnough((float) $periodFeeSummary['fee_value'], 1.5), 'fee reversal is subtracted from net fees');
    $assert($closeEnough((float) $periodCostSummary['cost_value'], $expectedCost), 'date-filtered cost ledger totals unit entries times quantity');
    $assert($closeEnough($actualContribution, $expectedContribution), 'date-filtered estimated contribution matches the staged ledger entries');

    $conn->rollback();
} catch (Throwable $error) {
    $conn->rollback();
    throw $error;
}

foreach ($tables as $table) {
    $assert($count($table) === $baseline[$table], $table . ' row count returned to baseline after staging report checks');
}
