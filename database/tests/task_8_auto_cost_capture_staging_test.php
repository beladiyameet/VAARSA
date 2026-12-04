<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/catalog.php';
require_once dirname(__DIR__, 2) . '/app/admin_reporting.php';

if ($conn->query('SELECT DATABASE()')->fetch_row()[0] !== 'o_product_task4_restore_20261022') {
    throw new RuntimeException('Refusing to run: set DB_NAME to the isolated reporting staging database.');
}
if ($conn->query("SHOW COLUMNS FROM products LIKE 'unit_cost'")->num_rows !== 1) {
    throw new RuntimeException('Apply the catalog unit-cost migration to isolated staging before running this test.');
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

$baseline = [];
foreach (['users', 'orders', 'cod', 'products', 'order_line_cost_snapshots'] as $table) {
    $baseline[$table] = (int) $conn->query("SELECT COUNT(*) FROM `$table`")->fetch_row()[0];
}
$assert($baseline['users'] === 5 && $baseline['orders'] === 51 && $baseline['cod'] === 34 && $baseline['products'] === 7, 'expected staging baseline is present');
$assert((int) $conn->query('SELECT COUNT(*) FROM products WHERE unit_cost IS NOT NULL')->fetch_row()[0] === 0, 'existing products remain unpriced after additive migration');
$assert(adminReportingMoney('0.00', true) === '0.00', 'zero purchase cost is valid');
$assert(adminReportingMoney('99999999.99', true) === '99999999.99', 'maximum DECIMAL(10,2) purchase cost is valid');
$assert(adminReportingMoney('100000000.00', true) === null, 'purchase cost above DECIMAL(10,2) range is rejected');
$assert(adminReportingMoney('1e2', true) === null, 'exponential purchase cost input is rejected');

$candidate = $conn->query(
    "SELECT id FROM products WHERE is_active = 1 AND display_location IN ('home', 'both') ORDER BY id LIMIT 1"
)->fetch_assoc();
$userId = (int) $conn->query('SELECT MIN(id) FROM users')->fetch_row()[0];
if ($candidate === null || $userId < 1) {
    throw new RuntimeException('Staging fixture requires an active Home product and customer.');
}
$productId = (int) $candidate['id'];
$productIdForUpdate = $productId;
$costKnown = '123.45';
$costLater = '234.56';
$unitPrice = '987.65';
$quantity = 2;
$orderGroupId = (string) random_int(800000000000000, 899999999999999);
$conn->begin_transaction();
try {
    $updateCost = $conn->prepare('UPDATE products SET unit_cost = ? WHERE id = ?');
    $updateCost->bind_param('si', $costKnown, $productIdForUpdate);
    $updateCost->execute();
    $updateCost->close();

    $cartProduct = catalogCartItem($conn, [
        'table' => 'products',
        'id' => $productId,
        'quantity' => $quantity,
        'price' => '0.01',
    ], true);
    $canonicalSellingPrice = (string) $conn->query("SELECT price FROM products WHERE id = $productId")->fetch_row()[0];
    $assert(
        $cartProduct !== null &&
        (string) $cartProduct['price'] === $canonicalSellingPrice &&
        (string) $cartProduct['unit_cost'] === $costKnown,
        'locked checkout catalog read uses canonical selling price and current purchase cost, not forged cart price'
    );

    $insertOrder = $conn->prepare(
        "INSERT INTO orders
         (order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method,
          payment_status, fulfillment_status, quantity, product_name_snapshot)
         VALUES (?, ?, ?, 'products', ?, ?, 'cod', 'pending', 'pending', ?, 'Task 8 automatic cost fixture')"
    );
    $insertOrder->bind_param('siiisi', $orderGroupId, $userId, $productId, $productId, $unitPrice, $quantity);
    $insertOrder->execute();
    $knownLineId = (int) $conn->insert_id;
    $insertOrder->close();
    catalogRecordOrderCostSnapshot($conn, $knownLineId, (string) $cartProduct['unit_cost']);

    $snapshot = $conn->query(
        "SELECT unit_cost, recorded_by FROM order_line_cost_snapshots WHERE order_line_id = $knownLineId"
    )->fetch_assoc();
    $assert(
        $snapshot !== null && (string) $snapshot['unit_cost'] === $costKnown && $snapshot['recorded_by'] === 'system:checkout',
        'known unit cost is snapshotted for a new pending COD order line with explicit system attribution'
    );

    $updateCost = $conn->prepare('UPDATE products SET unit_cost = ? WHERE id = ?');
    $updateCost->bind_param('si', $costLater, $productIdForUpdate);
    $updateCost->execute();
    $updateCost->close();
    $savedSnapshot = (string) $conn->query(
        "SELECT unit_cost FROM order_line_cost_snapshots WHERE order_line_id = $knownLineId"
    )->fetch_row()[0];
    $assert($savedSnapshot === $costKnown, 'later product-cost changes do not rewrite the order-line snapshot');

    $unknownCost = null;
    $updateCost = $conn->prepare('UPDATE products SET unit_cost = ? WHERE id = ?');
    $updateCost->bind_param('si', $unknownCost, $productIdForUpdate);
    $updateCost->execute();
    $updateCost->close();
    $unknownProduct = catalogCartItem($conn, ['table' => 'products', 'id' => $productId], true);
    $assert($unknownProduct !== null && $unknownProduct['unit_cost'] === null, 'unknown purchase cost remains NULL in the locked catalog read');

    $insertUnknownOrder = $conn->prepare(
        "INSERT INTO orders
         (order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method,
          payment_status, fulfillment_status, quantity, product_name_snapshot)
         VALUES (?, ?, ?, 'products', ?, ?, 'cod', 'pending', 'pending', ?, 'Task 8 unknown cost fixture')"
    );
    $insertUnknownOrder->bind_param('siiisi', $orderGroupId, $userId, $productId, $productId, $unitPrice, $quantity);
    $insertUnknownOrder->execute();
    $unknownLineId = (int) $conn->insert_id;
    $insertUnknownOrder->close();
    catalogRecordOrderCostSnapshot($conn, $unknownLineId, null);
    $assert(
        (int) $conn->query("SELECT COUNT(*) FROM order_line_cost_snapshots WHERE order_line_id = $unknownLineId")->fetch_row()[0] === 0,
        'unknown unit cost creates no false zero or fabricated snapshot'
    );

    try {
        catalogRecordOrderCostSnapshot($conn, $unknownLineId, 'not-a-cost');
        $assert(false, 'malformed catalog cost is rejected');
    } catch (RuntimeException $error) {
        $assert(true, 'malformed catalog cost is rejected');
    }
} finally {
    $conn->rollback();
}

foreach ($baseline as $table => $count) {
    $after = (int) $conn->query("SELECT COUNT(*) FROM `$table`")->fetch_row()[0];
    $assert($after === $count, "$table count is unchanged after rollback");
}
$fixtureCount = (int) $conn->query(
    "SELECT COUNT(*) FROM orders WHERE product_name_snapshot IN ('Task 8 automatic cost fixture', 'Task 8 unknown cost fixture')"
)->fetch_row()[0];
$assert($fixtureCount === 0, 'rollback removed synthetic order lines and their cost snapshots');
