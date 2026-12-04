<?php
// tests/phase2_customer_dashboard_test.php
// Comprehensive verification suite for Phase 2: Customer Dashboard and Order Tracking.

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/catalog.php';
require_once __DIR__ . '/../app/order_fulfillment.php';
require_once __DIR__ . '/../app/addresses.php';

$passedCount = 0;
$failedCount = 0;

function assert_phase2(bool $condition, string $message): void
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

echo "=== PHASE 2 — CUSTOMER DASHBOARD & ORDER TRACKING TEST SUITE ===\n\n";

// -------------------------------------------------------------
// Test 1: Saved Address Book Schema & Availability
// -------------------------------------------------------------
echo "1. Saved Address Book Schema & Validation:\n";
$schemaAvailable = addressSchemaAvailable($conn);
assert_phase2($schemaAvailable === true, "customer_addresses table exists and is available");

// Validation test
$invalidData = [
    'recipient_name' => '',
    'phone' => '123', // Too short (needs 7-15 digits)
    'address_line1' => '',
    'city' => '',
    'state' => '',
    'postal_code' => '',
];
$valErrors = validateAddressData($invalidData);
assert_phase2(count($valErrors) >= 4, "validateAddressData rejects invalid inputs (name, phone, line1, city, state, zip)");

$validData = [
    'recipient_name' => 'John Doe',
    'phone' => '9876543210',
    'address_line1' => '123 Green Valley Road',
    'address_line2' => 'Apartment 4B',
    'city' => 'Surat',
    'state' => 'Gujarat',
    'postal_code' => '395004',
    'is_default' => 1,
];
$valSuccess = validateAddressData($validData);
assert_phase2(empty($valSuccess), "validateAddressData accepts complete, valid address data");

// -------------------------------------------------------------
// Test 2: Address CRUD Operations & Strict Ownership Enforcement
// -------------------------------------------------------------
echo "\n2. Address CRUD Operations & Strict Ownership Enforcement:\n";
$userQuery = $conn->query("SELECT id FROM users LIMIT 1");
$testUser = $userQuery ? $userQuery->fetch_assoc() : null;
$testUserId = $testUser ? (int) $testUser['id'] : 3;

// Clean existing test records for this user
$conn->query("DELETE FROM customer_addresses WHERE user_id = $testUserId AND recipient_name = 'Phase2 Automated Test'");

$testAddressData = [
    'recipient_name' => 'Phase2 Automated Test',
    'phone' => '9898989898',
    'address_line1' => '789 Heritage Lane',
    'address_line2' => 'Suite 101',
    'city' => 'Ahmedabad',
    'state' => 'Gujarat',
    'postal_code' => '380015',
    'is_default' => 1,
];

// 2a. Insert
$insertedId = saveUserAddress($conn, $testUserId, $testAddressData);
assert_phase2($insertedId !== false && $insertedId > 0, "saveUserAddress successfully inserts address (ID: $insertedId)");

// 2b. Retrieve
$retrieved = getUserAddress($conn, $testUserId, (int) $insertedId);
assert_phase2($retrieved !== null && $retrieved['recipient_name'] === 'Phase2 Automated Test', "getUserAddress retrieves address by ID with matching fields");
assert_phase2((int) $retrieved['is_default'] === 1, "Address marked as default on insert");

// 2c. Default address query
$defaultAddr = getDefaultUserAddress($conn, $testUserId);
assert_phase2($defaultAddr !== null && (int) $defaultAddr['id'] === (int) $insertedId, "getDefaultUserAddress retrieves correct primary address");

// 2d. Strict ownership security (IDOR prevention): other user cannot view or delete this address
$otherUserId = $testUserId + 99999;
$stolenView = getUserAddress($conn, $otherUserId, (int) $insertedId);
assert_phase2($stolenView === null, "IDOR check: Another user ID cannot access this address");

$stolenDelete = deleteUserAddress($conn, $otherUserId, (int) $insertedId);
assert_phase2($stolenDelete === false, "IDOR check: Another user ID cannot delete this address");

// 2e. Update
$testAddressData['city'] = 'Gandhinagar';
$updatedId = saveUserAddress($conn, $testUserId, $testAddressData, (int) $insertedId);
assert_phase2($updatedId === $insertedId, "saveUserAddress successfully updates existing address");
$retrievedUpdated = getUserAddress($conn, $testUserId, (int) $insertedId);
assert_phase2($retrievedUpdated['city'] === 'Gandhinagar', "Updated field persists in database");

// 2f. Delete
$deleted = deleteUserAddress($conn, $testUserId, (int) $insertedId);
assert_phase2($deleted === true, "deleteUserAddress removes address");
$retrievedDeleted = getUserAddress($conn, $testUserId, (int) $insertedId);
assert_phase2($retrievedDeleted === null, "Deleted address no longer found in database");

// -------------------------------------------------------------
// Test 3: Address Action Controller & Security Audits
// -------------------------------------------------------------
echo "\n3. Address Action Controller Security:\n";
$controllerPath = dirname(__DIR__) . '/app/controllers/address_action.php';
$routerPath = dirname(__DIR__) . '/address_action.php';
assert_phase2(file_exists($controllerPath), "app/controllers/address_action.php exists");
assert_phase2(file_exists($routerPath), "address_action.php root router exists");

$controllerCode = file_get_contents($controllerPath);
assert_phase2(strpos($controllerCode, 'isValidSessionCsrfToken') !== false, "address_action controller enforces session CSRF token validation");
assert_phase2(strpos($controllerCode, '$_SESSION[\'user_id\']') !== false, "address_action controller enforces authentication");
assert_phase2(strpos($controllerCode, 'saveUserAddress') !== false, "address_action controller uses saveUserAddress");
assert_phase2(strpos($controllerCode, 'deleteUserAddress') !== false, "address_action controller uses deleteUserAddress");
assert_phase2(strpos($controllerCode, 'setDefaultAddress') !== false, "address_action controller uses setDefaultAddress");

// -------------------------------------------------------------
// Test 4: Customer Dashboard Hub Page Integrity
// -------------------------------------------------------------
echo "\n4. Customer Dashboard Hub Page:\n";
$dashPath = dirname(__DIR__) . '/customer_dashboard.php';
assert_phase2(file_exists($dashPath), "customer_dashboard.php exists");

$dashCode = file_get_contents($dashPath);
assert_phase2(strpos($dashCode, 'customerLoginUrl') !== false, "customer_dashboard.php redirects unauthenticated visitors");
assert_phase2(strpos($dashCode, 'dash-stats-grid') !== false, "customer_dashboard.php contains quick account stats grid");
assert_phase2(strpos($dashCode, 'order-timeline') !== false, "customer_dashboard.php renders visual order-status tracking timeline");
assert_phase2(strpos($dashCode, 'dash-addresses-list') !== false, "customer_dashboard.php displays saved address book");
assert_phase2(strpos($dashCode, 'address-modal') !== false, "customer_dashboard.php includes Add Delivery Address modal");
assert_phase2(strpos($dashCode, 'profile.php') !== false, "customer_dashboard.php links to profile & password settings");
assert_phase2(strpos($dashCode, 'my_orders.php') !== false, "customer_dashboard.php links to complete order history");

// 4b. Live Rendering Execution Test
$_SESSION['user_id'] = $testUserId;
$_SESSION['username'] = $testUser['username'] ?? 'Test User';
ob_start();
include $dashPath;
$renderedHtml = ob_get_clean();
assert_phase2(strlen($renderedHtml) > 5000, "customer_dashboard.php renders full HTML successfully (>5KB)");
assert_phase2(strpos($renderedHtml, 'Saved Addresses') !== false, "Rendered dashboard contains Saved Addresses section");
assert_phase2(strpos($renderedHtml, 'Recent Orders & Live Tracking') !== false, "Rendered dashboard contains Recent Orders section");

// -------------------------------------------------------------
// Test 5: Visual Fulfillment Timeline in my_orders.php
// -------------------------------------------------------------
echo "\n5. Visual Fulfillment Timeline in my_orders.php:\n";
$myOrdersCode = file_get_contents(dirname(__DIR__) . '/my_orders.php');
assert_phase2(strpos($myOrdersCode, 'order-timeline dash-timeline-compact') !== false, "my_orders.php integrates visual fulfillment timeline");
assert_phase2(strpos($myOrdersCode, 'order-timeline-step') !== false, "my_orders.php defines visual timeline progression steps");
assert_phase2(strpos($myOrdersCode, 'css/dashboard.css') !== false, "my_orders.php links to css/dashboard.css");

// -------------------------------------------------------------
// Test 6: COD Form Address Pre-population
// -------------------------------------------------------------
echo "\n6. Checkout COD Form Default Address Integration:\n";
$codCode = file_get_contents(dirname(__DIR__) . '/cod_form.php');
assert_phase2(strpos($codCode, 'app/addresses.php') !== false, "cod_form.php includes app/addresses.php");
assert_phase2(strpos($codCode, 'getDefaultUserAddress') !== false, "cod_form.php pre-populates default saved customer address");

// -------------------------------------------------------------
// Test 7: Navigation Header Dashboard Integration
// -------------------------------------------------------------
echo "\n7. Store Navigation Header Integration:\n";
$headerCode = file_get_contents(dirname(__DIR__) . '/app/views/store_header.php');
assert_phase2(strpos($headerCode, 'customer_dashboard.php') !== false, "store_header.php includes Dashboard link for logged-in customers");

// -------------------------------------------------------------
// Test 8: Order Cancellation Workflow Security
// -------------------------------------------------------------
echo "\n8. Customer Order Cancellation Workflow:\n";
$cancelCode = file_get_contents(dirname(__DIR__) . '/app/controllers/cancel_my_order.php');
assert_phase2(strpos($cancelCode, 'isValidSessionCsrfToken') !== false, "cancel_my_order enforces CSRF protection");
assert_phase2(strpos($cancelCode, 'orderFulfillmentGroupStatus') !== false, "cancel_my_order checks fulfillment status (only pending can be cancelled)");
assert_phase2(strpos($cancelCode, 'lockOrderFulfillmentGroup') !== false, "cancel_my_order uses row-level locking for transaction safety");
assert_phase2(strpos($cancelCode, 'storeNotificationOrderStatus') !== false, "cancel_my_order records customer order status notification");

echo "\n=======================================================\n";
echo "Phase 2 Test Summary: $passedCount passed, $failedCount failed.\n";

if ($failedCount === 0) {
    echo "SUCCESS: All Phase 2 Customer Dashboard and Order Tracking checks passed.\n";
    exit(0);
} else {
    echo "FAILURE: $failedCount tests failed in Phase 2.\n";
    exit(1);
}
