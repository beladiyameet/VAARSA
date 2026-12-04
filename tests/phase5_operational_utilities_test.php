<?php
/**
 * Phase 5 Operational Admin Utilities Automated Test Suite
 *
 * Verifies:
 * 1. Database schema: stock_movements table and orders.admin_notes column.
 * 2. Stock movement logging, reservation, restoration, and manual adjustments.
 * 3. Movement querying and aggregate stats.
 * 4. Printable Order Invoice Generator (print_invoice.php).
 * 5. Warehouse Packing Slip Generator (print_packing_slip.php).
 * 6. Email Outbox Delivery Monitor (email_monitor.php) and manual retry.
 * 7. Admin navigation and document action button integrations.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/app/inventory.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';
require_once dirname(__DIR__) . '/app/order_fulfillment.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$passedCount = 0;
$failedCount = 0;

function assert_phase5(bool $condition, string $message): void
{
    global $passedCount, $failedCount;
    if ($condition) {
        echo " [PASS] $message\n";
        $passedCount++;
    } else {
        echo " [FAIL] $message\n";
        $failedCount++;
    }
}

echo "=== PHASE 5 — OPERATIONAL ADMIN UTILITIES TEST SUITE ===\n\n";

// -------------------------------------------------------------
// Test 1: Database Schema Verification
// -------------------------------------------------------------
echo "1. Database Schema Verification:\n";
$tblRes = $conn->query("SHOW TABLES LIKE 'stock_movements'");
assert_phase5($tblRes && $tblRes->num_rows === 1, "stock_movements ledger table exists in database");

$colRes = $conn->query("SHOW COLUMNS FROM orders LIKE 'admin_notes'");
assert_phase5($colRes && $colRes->num_rows === 1, "orders table contains admin_notes column");

$idxRes = $conn->query("SHOW INDEX FROM stock_movements WHERE Key_name = 'idx_stock_product_created'");
assert_phase5($idxRes && $idxRes->num_rows >= 1, "stock_movements has composite index (product_id, created_at)");

$typeCol = $conn->query("SHOW COLUMNS FROM stock_movements LIKE 'movement_type'")->fetch_assoc();
assert_phase5(
    strpos($typeCol['Type'], 'order_reservation') !== false && strpos($typeCol['Type'], 'restock') !== false,
    "movement_type column is an ENUM containing standard inventory movement event keys"
);

// -------------------------------------------------------------
// Test 2: Stock Movement Ledger Logging & Querying
// -------------------------------------------------------------
echo "\n2. Stock Movement Ledger Logging & Delta Tracking:\n";

// Pick an active product for testing
$testProd = $conn->query("SELECT id, name, stock_quantity FROM products WHERE is_active = 1 LIMIT 1")->fetch_assoc();
$testId = (int) $testProd['id'];
$origStock = (int) $testProd['stock_quantity'];

// Test direct record movement
$recordOk = inventoryRecordMovement($conn, $testId, 'restock', 15, $origStock + 15, 'TEST-REF-001', 'test_admin', 'Supplier restock testing');
assert_phase5($recordOk, "inventoryRecordMovement successfully logs movement event");

// Test query movements
$recentMovements = inventoryGetMovements($conn, $testId, 'restock', 5);
assert_phase5(!empty($recentMovements), "inventoryGetMovements retrieves logged movement");
assert_phase5((int) $recentMovements[0]['quantity_change'] === 15, "Logged movement records accurate quantity change (+15)");
assert_phase5($recentMovements[0]['reference_id'] === 'TEST-REF-001', "Logged movement preserves reference ID");

// Test aggregate movement stats
$movementStats = inventoryGetMovementStats($conn);
assert_phase5(isset($movementStats['total_movements']) && $movementStats['total_movements'] > 0, "inventoryGetMovementStats returns total movements count");
assert_phase5(isset($movementStats['restock_units']) && $movementStats['restock_units'] >= 15, "inventoryGetMovementStats aggregates positive restock units");

// Clean up direct test movement
$conn->query("DELETE FROM stock_movements WHERE reference_id = 'TEST-REF-001' AND actor_username = 'test_admin'");

// -------------------------------------------------------------
// Test 3: Integrated Reservation & Restoration Ledger Tracking
// -------------------------------------------------------------
echo "\n3. Reservation & Restoration Delta Audit:\n";

// Reset stock to known state
$conn->query("UPDATE products SET stock_quantity = 50 WHERE id = $testId");

// Reserve 4 units
$testOrderRef = 'ORD-TEST-' . time();
$reserveOk = inventoryReserveStock($conn, $testId, 4, $testOrderRef, 'test_user');
assert_phase5($reserveOk, "inventoryReserveStock reserves 4 units");

$checkStock = inventoryGetProductStock($conn, $testId);
assert_phase5($checkStock['stock_quantity'] === 46, "Product stock decremented from 50 to 46");

$resLog = inventoryGetMovements($conn, $testId, 'order_reservation', 1);
assert_phase5(!empty($resLog) && (int) $resLog[0]['quantity_change'] === -4, "inventoryReserveStock automatically logged negative delta (-4) in stock_movements");
assert_phase5($resLog[0]['reference_id'] === $testOrderRef, "Movement ledger row references customer order reference");

// Restore 4 units
$restoreOk = inventoryRestoreStock($conn, $testId, 4, $testOrderRef, 'test_admin', 'Customer cancellation test');
assert_phase5($restoreOk, "inventoryRestoreStock restores 4 units");

$checkStockRestored = inventoryGetProductStock($conn, $testId);
assert_phase5($checkStockRestored['stock_quantity'] === 50, "Product stock restored back to 50");

$restLog = inventoryGetMovements($conn, $testId, 'order_cancellation', 1);
assert_phase5(!empty($restLog) && (int) $restLog[0]['quantity_change'] === 4, "inventoryRestoreStock automatically logged positive delta (+4) in stock_movements");

// Restore original stock
$conn->query("UPDATE products SET stock_quantity = $origStock WHERE id = $testId");
$conn->query("DELETE FROM stock_movements WHERE reference_id = '$testOrderRef'");

// -------------------------------------------------------------
// Test 4: Manual Stock Adjustment with Reason Logging
// -------------------------------------------------------------
echo "\n4. Manual Stock Adjustment & Audit Integration:\n";

$targetStock = $origStock + 10;
$adjustOk = inventoryAdjustStockManual($conn, $testId, $targetStock, 'unit_test_admin', 'supplier_delivery', 'Received shipment batch #2026-X');
assert_phase5($adjustOk, "inventoryAdjustStockManual adjusts stock to target count");

$verifyStock = inventoryGetProductStock($conn, $testId);
assert_phase5($verifyStock['stock_quantity'] === $targetStock, "Stock accurately updated in database");

$adjLogs = inventoryGetMovements($conn, $testId, null, 1);
assert_phase5(!empty($adjLogs) && (int) $adjLogs[0]['quantity_change'] === 10, "Manual adjustment logged accurate delta (+10)");
assert_phase5(strpos($adjLogs[0]['notes'], 'supplier_delivery') !== false, "Movement ledger preserves admin reason code");

// Revert to original
inventoryAdjustStockManual($conn, $testId, $origStock, 'unit_test_admin', 'correction', 'Reverting test adjustment');
$conn->query("DELETE FROM stock_movements WHERE actor_username = 'unit_test_admin'");

// -------------------------------------------------------------
// Test 5: Printable Order Invoice Generator (print_invoice.php)
// -------------------------------------------------------------
echo "\n5. Order Invoice Generator (print_invoice.php):\n";

$invoicePath = dirname(__DIR__) . '/admin_panel/print_invoice.php';
assert_phase5(file_exists($invoicePath), "admin_panel/print_invoice.php exists");

$invoiceContent = file_get_contents($invoicePath);
assert_phase5(strpos($invoiceContent, "lockOrderFulfillmentGroup") !== false, "print_invoice.php loads full order group details");
assert_phase5(strpos($invoiceContent, "TAX INVOICE") !== false, "print_invoice.php renders official TAX INVOICE header");
assert_phase5(strpos($invoiceContent, "VAARSA") !== false, "print_invoice.php includes Vaarsa brand title");
assert_phase5(strpos($invoiceContent, "Billed &amp; Shipped To") !== false, "print_invoice.php includes customer billing/shipping details");
assert_phase5(strpos($invoiceContent, "window.print()") !== false, "print_invoice.php provides 1-click print invoice button");
assert_phase5(strpos($invoiceContent, "@media print") !== false, "print_invoice.php includes dedicated print-optimized media styles");
assert_phase5(strpos($invoiceContent, "GST (5% Included)") !== false, "print_invoice.php includes itemized tax computation");

// -------------------------------------------------------------
// Test 6: Warehouse Packing Slip Generator (print_packing_slip.php)
// -------------------------------------------------------------
echo "\n6. Warehouse Packing Slip Generator (print_packing_slip.php):\n";

$packingPath = dirname(__DIR__) . '/admin_panel/print_packing_slip.php';
assert_phase5(file_exists($packingPath), "admin_panel/print_packing_slip.php exists");

$packingContent = file_get_contents($packingPath);
assert_phase5(strpos($packingContent, "VAARSA FULFILLMENT") !== false, "print_packing_slip.php renders fulfillment header");
assert_phase5(strpos($packingContent, "PACKING SLIP") !== false, "print_packing_slip.php renders packing slip document title");
assert_phase5(strpos($packingContent, "checkbox-box") !== false, "print_packing_slip.php includes item checklist checkboxes");
assert_phase5(strpos($packingContent, "Packed &amp; Verified By") !== false, "print_packing_slip.php provides warehouse verification sign-off blocks");
assert_phase5(strpos($packingContent, "Warehouse Packaging Notes") !== false, "print_packing_slip.php provides organic handling instructions");
assert_phase5(strpos($packingContent, "window.print()") !== false, "print_packing_slip.php provides 1-click print slip button");

// -------------------------------------------------------------
// Test 7: Email Delivery & Outbox Monitor (email_monitor.php)
// -------------------------------------------------------------
echo "\n7. Email Outbox Delivery Monitor (email_monitor.php):\n";

$monitorPath = dirname(__DIR__) . '/admin_panel/email_monitor.php';
assert_phase5(file_exists($monitorPath), "admin_panel/email_monitor.php exists");

$monitorContent = file_get_contents($monitorPath);
assert_phase5(strpos($monitorContent, "storeNotificationGetOutboxStats") !== false, "email_monitor.php queries aggregate outbox statistics");
assert_phase5(strpos($monitorContent, "storeNotificationRetryOrderEmail") !== false, "email_monitor.php handles manual email retries");
assert_phase5(strpos($monitorContent, "openPreview") !== false, "email_monitor.php provides interactive HTML email preview modal");
assert_phase5(strpos($monitorContent, "previewIframe") !== false, "email_monitor.php renders sandboxed iframe for email HTML");

$outboxStats = storeNotificationGetOutboxStats($conn);
assert_phase5(is_array($outboxStats) && isset($outboxStats['total']), "storeNotificationGetOutboxStats returns structured stats array");

// -------------------------------------------------------------
// Test 8: Admin Navigation & Document Button Integration
// -------------------------------------------------------------
echo "\n8. Admin Navigation & Document Button Integration:\n";

$viewOrdersContent = file_get_contents(dirname(__DIR__) . '/admin_panel/view_orders.php');
assert_phase5(strpos($viewOrdersContent, "inventory_ledger.php") !== false, "view_orders.php navigation links to Stock Ledger");
assert_phase5(strpos($viewOrdersContent, "email_monitor.php") !== false, "view_orders.php navigation links to Email Monitor");
assert_phase5(strpos($viewOrdersContent, "print_invoice.php?order_id=") !== false, "view_orders.php provides 1-click Invoice print action");
assert_phase5(strpos($viewOrdersContent, "print_packing_slip.php?order_id=") !== false, "view_orders.php provides 1-click Packing Slip print action");

$dashboardContent = file_get_contents(dirname(__DIR__) . '/admin_panel/dashboard.php');
assert_phase5(strpos($dashboardContent, "inventory_ledger.php") !== false, "dashboard.php links to Stock Movements Ledger");
assert_phase5(strpos($dashboardContent, "email_monitor.php") !== false, "dashboard.php navigation links to Email Monitor");

$ledgerContent = file_get_contents(dirname(__DIR__) . '/admin_panel/inventory_ledger.php');
assert_phase5(strpos($ledgerContent, "Quick Restock &amp; Stock Adjustment") !== false, "inventory_ledger.php renders quick restock form");
assert_phase5(strpos($ledgerContent, "inventoryAdjustStockManual") !== false, "inventory_ledger.php processes manual stock adjustment");

echo "\n=======================================================\n";
echo "PHASE 5 TEST SUMMARY: $passedCount Passed, $failedCount Failed\n";
echo "=======================================================\n";

if ($failedCount > 0) {
    exit(1);
}
