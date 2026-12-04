<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/order_fulfillment.php';
require_once dirname(__DIR__, 2) . '/app/order_payments.php';
require_once dirname(__DIR__, 2) . '/app/admin_reporting.php';

if ($conn->query('SELECT DATABASE()')->fetch_row()[0] !== 'o_product_task4_restore_20261022') {
    throw new RuntimeException('Refusing to run: set DB_NAME to the isolated reporting staging database.');
}
if (!adminReportingSchemaAvailable($conn)) {
    throw new RuntimeException('Apply the accounting reporting migration to isolated staging before running this test.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};
$expectInvalid = static function (callable $operation, string $message) use ($assert): void {
    try {
        $operation();
    } catch (InvalidArgumentException $error) {
        $assert(true, $message);
        return;
    }
    $assert(false, $message);
};

$assert(adminReportingDate('2026-10-22') === '2026-10-22', 'strict ISO date accepted');
$assert(adminReportingDate('2026-02-30') === null, 'impossible date rejected');
$assert(adminReportingMoney('0.00', true) === '0.00', 'zero cost accepted');
$assert(adminReportingMoney('-4.25', false, true) === '-4.25', 'signed cost adjustment accepted');
$assert(adminReportingMoney('1,000.00') === null, 'formatted client money rejected');
$assert(adminReportingMoney('0.00') === null, 'zero refund/fee rejected');
$assert(adminReportingCsvCell(" \t=HYPERLINK(\"x\")") === "' \t=HYPERLINK(\"x\")", 'CSV formula-like cells are neutralized after leading control/space characters');
$assert(adminReportingCsvCell('Vaarsa product') === 'Vaarsa product', 'ordinary CSV text remains unchanged');

$userId = (int) $conn->query('SELECT MIN(id) FROM users')->fetch_row()[0];
if ($userId < 1) {
    throw new RuntimeException('Staging fixture requires an existing customer row.');
}
$orderGroupId = (string) random_int(800000000000000, 899999999999999);
$adminEmail = 'task8.accounting.test@example.invalid';
$today = (string) $conn->query('SELECT CURDATE()')->fetch_row()[0];
$conn->begin_transaction();
try {
    $insertOrder = $conn->prepare(
        "INSERT INTO orders
         (order_id, user_id, product_id, product_table, total_price, payment_method, payment_status,
          fulfillment_status, quantity, product_name_snapshot)
         VALUES (?, ?, 1, 'products', ?, 'cod', 'pending', 'delivered', ?, 'Task 8 accounting fixture')"
    );
    $unitPriceA = '100.00';
    $quantityA = 2;
    $insertOrder->bind_param('sisi', $orderGroupId, $userId, $unitPriceA, $quantityA);
    $insertOrder->execute();
    $lineA = (int) $conn->insert_id;

    $unitPriceB = '20.00';
    $quantityB = 1;
    $insertOrder->bind_param('sisi', $orderGroupId, $userId, $unitPriceB, $quantityB);
    $insertOrder->execute();
    $lineB = (int) $conn->insert_id;
    $insertOrder->close();

    $group = lockOrderFulfillmentGroup($conn, $lineA);
    $assert(count($group) === 2, 'grouped delivered COD fixture locks as one checkout');
    $assert(confirmCodPaymentGroup($conn, $group, $adminEmail), 'payment confirmation records every group line');
    $collectionRows = (int) $conn->query(
        "SELECT COUNT(*) FROM cod_collection_events WHERE order_line_id IN ($lineA, $lineB)"
    )->fetch_row()[0];
    $collectionTotal = (float) $conn->query(
        "SELECT SUM(amount) FROM cod_collection_events WHERE order_line_id IN ($lineA, $lineB)"
    )->fetch_row()[0];
    $assert($collectionRows === 2 && abs($collectionTotal - 220.00) < 0.001, 'collection events preserve actual line amounts');
    $assert(!confirmCodPaymentGroup($conn, lockOrderFulfillmentGroup($conn, $lineA), $adminEmail), 'duplicate collection confirmation is rejected');

    adminReportingRecordRefund($conn, $lineA, '25.00', $today, 'Partial refund test', $adminEmail);
    $firstRefundId = (int) $conn->query(
        "SELECT id FROM order_refund_entries WHERE order_line_id = $lineA AND entry_type = 'refund' ORDER BY id DESC LIMIT 1"
    )->fetch_row()[0];
    adminReportingRecordRefund($conn, $lineA, '75.00', $today, 'Second partial refund test', $adminEmail);
    $expectInvalid(
        static fn() => adminReportingRecordRefund($conn, $lineA, '100.01', $today, 'Over-refund test', $adminEmail),
        'refund cannot exceed the remaining line total'
    );
    adminReportingReverseRefund($conn, $firstRefundId, '10.00', $today, 'Reverse test entry', $adminEmail);
    $netRefund = (float) $conn->query(
        "SELECT SUM(CASE WHEN entry_type = 'refund' THEN amount ELSE -amount END)
         FROM order_refund_entries WHERE order_line_id = $lineA"
    )->fetch_row()[0];
    $assert(abs($netRefund - 90.00) < 0.001, 'refund reversal is linked and netted without changing payment status');

    adminReportingRecordCostSnapshot($conn, $lineA, '40.00', $adminEmail);
    $expectInvalid(
        static fn() => adminReportingRecordCostSnapshot($conn, $lineA, '41.00', $adminEmail),
        'cost snapshot cannot be overwritten'
    );
    adminReportingAdjustCost($conn, $lineA, '-2.00', 'Cost correction test', $adminEmail);
    adminReportingAdjustCost($conn, $lineA, '3.00', 'Second cost correction test', $adminEmail);
    $expectInvalid(
        static fn() => adminReportingAdjustCost($conn, $lineA, '-50.00', 'Negative cost test', $adminEmail),
        'cost adjustment cannot make unit cost negative'
    );
    $effectiveCost = (float) $conn->query(
        "SELECT cs.unit_cost + COALESCE(SUM(a.unit_cost_delta), 0)
         FROM order_line_cost_snapshots cs LEFT JOIN order_cost_adjustments a ON a.order_line_id = cs.order_line_id
         WHERE cs.order_line_id = $lineA GROUP BY cs.id"
    )->fetch_row()[0];
    $assert(abs($effectiveCost - 41.00) < 0.001, 'cost adjustment history preserves the effective unit-cost snapshot');

    adminReportingRecordFee($conn, $lineA, '10.00', $today, 'Delivery fee test', $adminEmail);
    $feeId = (int) $conn->query(
        "SELECT id FROM order_fee_entries WHERE order_line_id = $lineA AND entry_type = 'fee' ORDER BY id DESC LIMIT 1"
    )->fetch_row()[0];
    adminReportingReverseFee($conn, $feeId, '2.00', $today, 'Reverse fee test', $adminEmail);
    $netFee = (float) $conn->query(
        "SELECT SUM(CASE WHEN entry_type = 'fee' THEN amount ELSE -amount END)
         FROM order_fee_entries WHERE order_line_id = $lineA"
    )->fetch_row()[0];
    $assert(abs($netFee - 8.00) < 0.001, 'fee reversals link to the original and preserve net fee');
    adminReportingRecordFee($conn, null, '5.00', $today, 'General fee test', $adminEmail);
    $globalFee = (int) $conn->query(
        "SELECT COUNT(*) FROM order_fee_entries WHERE order_line_id IS NULL AND description = 'General fee test'"
    )->fetch_row()[0];
    $assert($globalFee === 1, 'unallocated general fees can be recorded without an order-line reference');

    $paymentStatus = (string) $conn->query("SELECT payment_status FROM orders WHERE id = $lineA")->fetch_row()[0];
    $assert($paymentStatus === 'completed', 'refund and fee ledgers do not rewrite payment status');
    $assert(
        (int) $conn->query("SELECT COUNT(*) FROM cod_collection_events WHERE order_line_id IN ($lineA, $lineB) AND recorded_by = '" . $conn->real_escape_string($adminEmail) . "'")->fetch_row()[0] === 2,
        'collection ledger records the confirming admin'
    );
} finally {
    $conn->rollback();
}

$fixtures = (int) $conn->query(
    "SELECT COUNT(*) FROM orders WHERE product_name_snapshot = 'Task 8 accounting fixture'"
)->fetch_row()[0];
$assert($fixtures === 0, 'rollback removed all synthetic orders and dependent ledger entries');
$assert(
    (int) $conn->query('SELECT COUNT(*) FROM orders')->fetch_row()[0] === 51,
    'staging order baseline remains unchanged after rollback'
);
