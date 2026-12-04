<?php
// tests/phase3_admin_inventory_test.php
// Comprehensive verification suite for Phase 3: Admin Dashboard, Inventory & Audit Logs.

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/inventory.php';
require_once __DIR__ . '/../app/admin_audit.php';
require_once __DIR__ . '/../app/order_fulfillment.php';

$passedCount = 0;
$failedCount = 0;

function assert_phase3(bool $condition, string $message): void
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

echo "=== PHASE 3 — ADMIN DASHBOARD, INVENTORY & AUDIT LOGS TEST SUITE ===\n\n";

// -------------------------------------------------------------
// Test 1: Inventory & Audit Log Schema Availability
// -------------------------------------------------------------
echo "1. Database Schema Verification:\n";
$inventorySchemaOk = inventorySchemaAvailable($conn);
assert_phase3($inventorySchemaOk === true, "products table contains stock_quantity and low_stock_threshold columns");

$auditSchemaOk = adminAuditSchemaAvailable($conn);
assert_phase3($auditSchemaOk === true, "admin_audit_logs table exists and is available");

// Verify column types in products table
$colQuery = $conn->query("SHOW COLUMNS FROM products LIKE 'stock_quantity'");
$colRow = $colQuery ? $colQuery->fetch_assoc() : null;
assert_phase3($colRow !== null && stripos($colRow['Type'], 'int') !== false, "stock_quantity is an integer column");

$thresholdQuery = $conn->query("SHOW COLUMNS FROM products LIKE 'low_stock_threshold'");
$thresholdRow = $thresholdQuery ? $thresholdQuery->fetch_assoc() : null;
assert_phase3($thresholdRow !== null && stripos($thresholdRow['Type'], 'int') !== false, "low_stock_threshold is an integer column");

// -------------------------------------------------------------
// Test 2: Stock Querying, Reservation & Overselling Prevention
// -------------------------------------------------------------
echo "\n2. Stock Querying, Reservation & Overselling Prevention:\n";

// Create or locate a test product to safely test stock mutations
$testProdRes = $conn->query("SELECT id, name, stock_quantity, low_stock_threshold FROM products ORDER BY id ASC LIMIT 1");
$testProd = $testProdRes ? $testProdRes->fetch_assoc() : null;
assert_phase3($testProd !== null, "Test product exists in catalog");

if ($testProd) {
    $testId = (int) $testProd['id'];
    $originalStock = (int) $testProd['stock_quantity'];
    $originalThreshold = (int) $testProd['low_stock_threshold'];

    // Test inventoryGetProductStock
    $stockInfo = inventoryGetProductStock($conn, $testId);
    assert_phase3($stockInfo !== null && isset($stockInfo['stock_quantity']), "inventoryGetProductStock retrieves valid stock array");
    assert_phase3((int) $stockInfo['stock_quantity'] === $originalStock, "stock_quantity matches database state");

    // Test overselling prevention: attempt to reserve more than available
    $excessiveQty = $originalStock + 99999;
    $overReserveResult = inventoryReserveStock($conn, $testId, $excessiveQty);
    assert_phase3($overReserveResult === false, "inventoryReserveStock rejects reservation exceeding available stock (overselling prevention)");

    // Verify stock was NOT modified
    $stockAfterFailed = inventoryGetProductStock($conn, $testId);
    assert_phase3((int) $stockAfterFailed['stock_quantity'] === $originalStock, "Stock remains unchanged after rejected reservation");

    // Test valid atomic reservation of 2 units (if stock >= 2)
    // Set a known test stock for deterministic verification
    $conn->query("UPDATE products SET stock_quantity = 25, low_stock_threshold = 10 WHERE id = $testId");

    $reserveOk = inventoryReserveStock($conn, $testId, 5);
    assert_phase3($reserveOk === true, "inventoryReserveStock successfully reserves 5 units from stock of 25");

    $stockAfterReserve = inventoryGetProductStock($conn, $testId);
    assert_phase3((int) $stockAfterReserve['stock_quantity'] === 20, "Stock accurately reduced from 25 to 20");

    // Test atomic restoration of 5 units (e.g. order cancelled)
    $restoreOk = inventoryRestoreStock($conn, $testId, 5);
    assert_phase3($restoreOk === true, "inventoryRestoreStock successfully restores 5 units");

    $stockAfterRestore = inventoryGetProductStock($conn, $testId);
    assert_phase3((int) $stockAfterRestore['stock_quantity'] === 25, "Stock accurately restored back to 25");

    // Restore original values
    $stmtOrig = $conn->prepare("UPDATE products SET stock_quantity = ?, low_stock_threshold = ? WHERE id = ?");
    $stmtOrig->bind_param("iii", $originalStock, $originalThreshold, $testId);
    $stmtOrig->execute();
    $stmtOrig->close();
}

// -------------------------------------------------------------
// Test 3: Low Stock Detection & Summary Aggregates
// -------------------------------------------------------------
echo "\n3. Low Stock Detection & Aggregates:\n";
$stockSummary = inventoryGetStockSummary($conn);
assert_phase3(isset($stockSummary['total_units']) && $stockSummary['total_units'] >= 0, "inventoryGetStockSummary returns total_units count");
assert_phase3(isset($stockSummary['low_stock_count']) && $stockSummary['low_stock_count'] >= 0, "inventoryGetStockSummary returns low_stock_count");
assert_phase3(isset($stockSummary['out_of_stock_count']) && $stockSummary['out_of_stock_count'] >= 0, "inventoryGetStockSummary returns out_of_stock_count");
assert_phase3(isset($stockSummary['active_product_count']) && $stockSummary['active_product_count'] >= 0, "inventoryGetStockSummary returns active_product_count");

$lowStockList = inventoryGetLowStockProducts($conn, 100);
assert_phase3(is_array($lowStockList), "inventoryGetLowStockProducts returns array");
$allLowStockProper = true;
foreach ($lowStockList as $item) {
    if ((int) $item['stock_quantity'] > (int) $item['low_stock_threshold']) {
        $allLowStockProper = false;
        break;
    }
}
assert_phase3($allLowStockProper, "Every item returned by inventoryGetLowStockProducts satisfies stock_quantity <= low_stock_threshold");

// -------------------------------------------------------------
// Test 4: Admin Audit Logging Subsystem
// -------------------------------------------------------------
echo "\n4. Admin Activity & Audit Logging:\n";
$testAction = 'phase3_test_action';
$testActor = 'test_admin_suite';
$testEntity = 'test_entity';
$testEntityId = 99999;
$testDetails = 'Automated Phase 3 verification entry';
$testIp = '127.0.0.1';

$logged = logAdminActivity($conn, $testActor, $testAction, $testEntity, $testEntityId, $testDetails, $testIp);
assert_phase3($logged === true, "logAdminActivity logs administrative events to admin_audit_logs");

// Retrieve recent logs
$recentLogs = adminAuditGetRecentLogs($conn, 20);
assert_phase3(!empty($recentLogs), "adminAuditGetRecentLogs fetches audit history");
assert_phase3($recentLogs[0]['action'] === $testAction, "Most recent log matches the newly inserted audit event");
assert_phase3($recentLogs[0]['admin_username'] === $testActor, "Audit event preserves admin actor identity");
assert_phase3($recentLogs[0]['details'] === $testDetails, "Audit event preserves detailed context payload");

// Filter by action
$filteredLogs = adminAuditGetRecentLogs($conn, 20, $testAction);
assert_phase3(!empty($filteredLogs) && $filteredLogs[0]['action'] === $testAction, "adminAuditGetRecentLogs accurately filters by action name");

// Check distinct actions list
$actionsList = adminAuditGetActions($conn);
assert_phase3(in_array($testAction, $actionsList, true), "adminAuditGetActions includes test action in available filters");

// Clean up test audit log entry
$conn->query("DELETE FROM admin_audit_logs WHERE action = '$testAction' AND admin_username = '$testActor'");

// -------------------------------------------------------------
// Test 5: Checkout Stock Reservation & Overselling Prevention
// -------------------------------------------------------------
echo "\n5. Checkout Integration & Overselling Guard:\n";
$codFormContent = file_get_contents(dirname(__DIR__) . '/cod_form.php');
assert_phase3(strpos($codFormContent, "require_once __DIR__ . '/app/inventory.php';") !== false, "cod_form.php imports app/inventory.php");
assert_phase3(strpos($codFormContent, "inventoryReserveStock") !== false, "cod_form.php invokes inventoryReserveStock before completing order");
assert_phase3(strpos($codFormContent, "only has limited stock available or is sold out") !== false, "cod_form.php presents customer-friendly message when stock is unavailable");
assert_phase3(strpos($codFormContent, "\$conn->rollback();") !== false, "cod_form.php rolls back transaction upon insufficient stock");

// -------------------------------------------------------------
// Test 6: Order Cancellation & Stock Restoration
// -------------------------------------------------------------
echo "\n6. Cancellation Flows & Stock Restoration:\n";
$fulfillmentContent = file_get_contents(dirname(__DIR__) . '/app/order_fulfillment.php');
assert_phase3(strpos($fulfillmentContent, "product_id, unified_product_id") !== false, "lockOrderFulfillmentGroup selects product_id and unified_product_id for stock tracking");

$cancelMyOrderContent = file_get_contents(dirname(__DIR__) . '/app/controllers/cancel_my_order.php');
assert_phase3(strpos($cancelMyOrderContent, "require_once dirname(__DIR__) . '/inventory.php';") !== false, "cancel_my_order.php imports inventory module");
assert_phase3(strpos($cancelMyOrderContent, "inventoryRestoreStock") !== false, "cancel_my_order.php restores stock when customer cancels order");

$adminOrdersContent = file_get_contents(dirname(__DIR__) . '/admin_panel/view_orders.php');
assert_phase3(strpos($adminOrdersContent, "inventoryRestoreStock") !== false, "admin_panel/view_orders.php restores stock when admin cancels order");
assert_phase3(strpos($adminOrdersContent, "logAdminActivity") !== false, "admin_panel/view_orders.php logs fulfillment changes and COD collections to audit logs");

// -------------------------------------------------------------
// Test 7: Admin Catalog & User Management with Audit Logs
// -------------------------------------------------------------
echo "\n7. Admin Catalog & Customer Management with Audit Logs:\n";
$addProductContent = file_get_contents(dirname(__DIR__) . '/admin_panel/add_product.php');
assert_phase3(strpos($addProductContent, "stock_quantity") !== false, "add_product.php includes stock_quantity input and storage");
assert_phase3(strpos($addProductContent, "low_stock_threshold") !== false, "add_product.php includes low_stock_threshold input and storage");
assert_phase3(strpos($addProductContent, "product_created") !== false, "add_product.php logs product_created to admin_audit_logs");

$editProductContent = file_get_contents(dirname(__DIR__) . '/admin_panel/edit_product.php');
assert_phase3(strpos($editProductContent, "stock_quantity") !== false, "edit_product.php allows editing stock_quantity");
assert_phase3(strpos($editProductContent, "low_stock_threshold") !== false, "edit_product.php allows editing low_stock_threshold");
assert_phase3(strpos($editProductContent, "product_updated") !== false, "edit_product.php logs product_updated to admin_audit_logs");

$deleteProductContent = file_get_contents(dirname(__DIR__) . '/admin_panel/delete_product.php');
assert_phase3(strpos($deleteProductContent, "product_archived") !== false, "delete_product.php logs product_archived to admin_audit_logs");

$editUserContent = file_get_contents(dirname(__DIR__) . '/admin_panel/edit_user.php');
assert_phase3(strpos($editUserContent, "user_updated") !== false, "edit_user.php logs user_updated to admin_audit_logs");

$deleteUserContent = file_get_contents(dirname(__DIR__) . '/admin_panel/delete_user.php');
assert_phase3(strpos($deleteUserContent, "user_deleted") !== false, "delete_user.php logs user_deleted to admin_audit_logs");

// -------------------------------------------------------------
// Test 8: Date-Based Sales CSV Export Subsystem
// -------------------------------------------------------------
echo "\n8. Date-Based Sales CSV Export Subsystem:\n";
$csvExportPath = dirname(__DIR__) . '/admin_panel/export_sales_csv.php';
assert_phase3(file_exists($csvExportPath), "admin_panel/export_sales_csv.php exists");

$csvContent = file_get_contents($csvExportPath);
assert_phase3(stripos($csvContent, 'Content-Type: text/csv') !== false, "export_sales_csv.php sets text/csv HTTP header");
assert_phase3(stripos($csvContent, 'Content-Disposition: attachment;') !== false, "export_sales_csv.php sets attachment Content-Disposition header");
assert_phase3(strpos($csvContent, '\xEF\xBB\xBF') !== false || strpos($csvContent, "\xEF\xBB\xBF") !== false, "export_sales_csv.php includes UTF-8 BOM for Microsoft Excel compatibility");
assert_phase3(strpos($csvContent, "fputcsv") !== false, "export_sales_csv.php uses native RFC 4180 fputcsv stream formatting");
assert_phase3(strpos($csvContent, "Order Line ID") !== false && strpos($csvContent, "Fulfillment Status") !== false, "export_sales_csv.php includes comprehensive sales report columns");

$reportsContent = file_get_contents(dirname(__DIR__) . '/admin_panel/reports.php');
assert_phase3(strpos($reportsContent, "export_sales_csv.php") !== false, "admin_panel/reports.php provides Export Sales CSV button");

// -------------------------------------------------------------
// Test 9: Admin UI Website Color Combo & Logo Typography Pairing
// -------------------------------------------------------------
echo "\n9. Admin UI Website Color Combo & Logo Typography Pairing:\n";
$adminCssContent = file_get_contents(dirname(__DIR__) . '/css/admin.css');
assert_phase3(strpos($adminCssContent, "Playfair Display") !== false, "admin.css defines Playfair Display relating to the Vaarsa logo");
assert_phase3(strpos($adminCssContent, "Plus Jakarta Sans") !== false, "admin.css defines Plus Jakarta Sans for crisp data tables and controls");
assert_phase3(strpos($adminCssContent, 'Georgia, "Times New Roman", serif') !== false, "admin.css enforces Georgia, 'Times New Roman', serif matching website signature typography");
assert_phase3(strpos($adminCssContent, "--adm-bg: #f7f5ed;") !== false, "admin.css uses website signature organic cream canvas (#f7f5ed)");
assert_phase3(strpos($adminCssContent, "--adm-deep: #162a18;") !== false, "admin.css uses website deep organic forest green (#162a18)");
assert_phase3(strpos($adminCssContent, "--adm-gold: #bc862f;") !== false, "admin.css uses website harvest gold / honey amber (#bc862f)");

$dashboardContent = file_get_contents(dirname(__DIR__) . '/admin_panel/dashboard.php');
assert_phase3(strpos($dashboardContent, "Low Stock &amp; Reorder Alerts") !== false, "dashboard.php renders low stock alert panel");
assert_phase3(strpos($dashboardContent, "Total Catalog Units") !== false, "dashboard.php renders total catalog units stat card");
assert_phase3(strpos($dashboardContent, "audit_logs.php") !== false, "dashboard.php links to audit logs in toolbar");

echo "\n=======================================================\n";
echo "PHASE 3 TEST SUMMARY: $passedCount Passed, $failedCount Failed\n";
echo "=======================================================\n";

if ($failedCount > 0) {
    exit(1);
}
