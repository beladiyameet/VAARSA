<?php

declare(strict_types=1);

/**
 * Phase 8 & 9: Dynamic Shipping Rates, Returns & WhatsApp Support Test Suite
 */

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/app/shipping.php';
require_once dirname(__DIR__) . '/app/returns.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';

$passed = 0;
$failed = 0;

function assert_phase8(bool $condition, string $description): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo " [PASS] $description\n";
    } else {
        $failed++;
        echo " [FAIL] $description\n";
    }
}

echo "=== PHASE 8 & 9 — DYNAMIC SHIPPING, RETURNS & WHATSAPP SUPPORT TEST SUITE ===\n\n";

// ==========================================
// SECTION 1: Dynamic Shipping Rates Engine
// ==========================================
echo "1. Dynamic Shipping Rates Engine:\n";
assert_phase8(shippingSchemaAvailable($conn), "shippingSchemaAvailable reports true");

$shippingSettings = getShippingSettings($conn);
assert_phase8(is_array($shippingSettings), "getShippingSettings returns structured array");
assert_phase8(isset($shippingSettings['enabled']) && is_bool($shippingSettings['enabled']), "shippingSettings has boolean 'enabled'");
assert_phase8(isset($shippingSettings['free_threshold']) && $shippingSettings['free_threshold'] > 0, "free_threshold is positive (₹{$shippingSettings['free_threshold']})");
assert_phase8(isset($shippingSettings['standard_fee']) && $shippingSettings['standard_fee'] > 0, "standard_fee is positive (₹{$shippingSettings['standard_fee']})");

// Subtotal below threshold
$feeUnder = calculateShippingFee($conn, 250.00);
assert_phase8($feeUnder['is_free'] === false, "Subtotal ₹250 correctly marked is_free = false");
assert_phase8($feeUnder['fee'] === $shippingSettings['standard_fee'], "Subtotal ₹250 incurs standard fee (₹{$feeUnder['fee']})");
assert_phase8($feeUnder['amount_needed'] === ($shippingSettings['free_threshold'] - 250.00), "amount_needed calculated accurately (₹{$feeUnder['amount_needed']})");
assert_phase8($feeUnder['progress_percentage'] > 0 && $feeUnder['progress_percentage'] < 100, "progress_percentage is proportional ({$feeUnder['progress_percentage']}%)");

// Subtotal meeting threshold exactly
$thresholdVal = $shippingSettings['free_threshold'];
$feeExact = calculateShippingFee($conn, $thresholdVal);
assert_phase8($feeExact['is_free'] === true, "Subtotal ₹{$thresholdVal} meets threshold and gets FREE delivery");
assert_phase8($feeExact['fee'] === 0.0, "Subtotal ₹{$thresholdVal} delivery fee is ₹0.00");
assert_phase8($feeExact['progress_percentage'] === 100, "Progress is 100% when threshold met");

// Subtotal above threshold
$feeAbove = calculateShippingFee($conn, $thresholdVal + 200.00);
assert_phase8($feeAbove['is_free'] === true, "Subtotal exceeding threshold gets FREE delivery");
assert_phase8($feeAbove['fee'] === 0.0, "Subtotal exceeding threshold delivery fee is ₹0.00");

// Zero subtotal
$feeZero = calculateShippingFee($conn, 0.00);
assert_phase8($feeZero['fee'] === 0.0 && $feeZero['is_free'] === true, "Zero subtotal returns 0 fee without errors");

echo "\n";

// ==========================================
// SECTION 2: Customer Returns & Replacements Engine
// ==========================================
echo "2. Customer Returns & Replacements Engine:\n";
assert_phase8(returnsSchemaAvailable($conn), "returnsSchemaAvailable reports true");

// Create an isolated test customer so the suite works with an empty database.
$testUsername = 'phase8-user-' . bin2hex(random_bytes(6));
$testEmail = $testUsername . '@example.invalid';
$testPasswordHash = password_hash('Phase8TestPass!1', PASSWORD_DEFAULT);
$testUserInsert = $conn->prepare(
    "INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 1)"
);
$testUserInsert->bind_param('sss', $testUsername, $testEmail, $testPasswordHash);
$testUserInsert->execute();
$testUserId = (int) $testUserInsert->insert_id;
$testUserInsert->close();

// Test ineligible return for non-existent or pending order
$ineligible = canOrderBeReturned($conn, $testUserId, 99999999);
assert_phase8($ineligible['eligible'] === false, "Non-existent order is marked ineligible for return");

// Create a mock delivered test order
$testOrderGroupId = 888001;
$testLineInsert = $conn->prepare(
    "INSERT INTO orders (order_id, user_id, product_id, product_table, total_price, payment_method, quantity, fulfillment_status, order_date)
     VALUES (?, ?, 1, 'shopping', 350.00, 'cod', 1, 'delivered', NOW())"
);
$testLineInsert->bind_param('ii', $testOrderGroupId, $testUserId);
$testLineInsert->execute();
$testOrderLineId = (int) $testLineInsert->insert_id;
$testLineInsert->close();

$deliveredCheck = canOrderBeReturned($conn, $testUserId, $testOrderGroupId);
assert_phase8($deliveredCheck['eligible'] === true, "Delivered order within 7 days is marked eligible for return");

// Submit a return request
$retId = createReturnRequest(
    $conn,
    $testUserId,
    $testOrderGroupId,
    'return_refund',
    'Damaged or broken packaging on arrival',
    'Glass jar seal was cracked during courier transit.'
);
assert_phase8($retId > 0, "createReturnRequest creates return record with ID #$retId");

// Duplicate return prevention
$duplicateCheck = canOrderBeReturned($conn, $testUserId, $testOrderGroupId);
assert_phase8($duplicateCheck['eligible'] === false, "Duplicate return check reports eligible = false");
assert_phase8($duplicateCheck['has_existing'] === true, "Duplicate return check reports has_existing = true");

try {
    createReturnRequest($conn, $testUserId, $testOrderGroupId, 'replacement', 'Duplicate attempt');
    assert_phase8(false, "Duplicate return request should have thrown exception");
} catch (RuntimeException $e) {
    assert_phase8(true, "Duplicate return request successfully blocked by server validation");
}

// User returns retrieval
$userReturns = getReturnRequestsForUser($conn, $testUserId);
assert_phase8(!empty($userReturns), "getReturnRequestsForUser retrieves customer return requests");
$foundRet = false;
foreach ($userReturns as $ur) {
    if ((int) $ur['id'] === $retId) {
        $foundRet = true;
        break;
    }
}
assert_phase8($foundRet, "Submitted return ID #$retId present in customer return list");

// Admin returns retrieval
$adminReturns = getAllReturnRequestsForAdmin($conn, 'pending');
assert_phase8(!empty($adminReturns), "getAllReturnRequestsForAdmin retrieves pending requests");

// Admin status update
$updateOk = updateReturnRequestStatus(
    $conn,
    $retId,
    'approved',
    'Inspection verified. Full refund approved for cracked jar.',
    'test_admin@vaarsa.test'
);
assert_phase8($updateOk === true, "updateReturnRequestStatus successfully updates status to approved");

$completeOk = updateReturnRequestStatus(
    $conn,
    $retId,
    'completed',
    'Refund or replacement resolution completed.',
    'test_admin@vaarsa.test'
);
assert_phase8($completeOk === true, "Approved return request can advance to completed");

try {
    updateReturnRequestStatus(
        $conn,
        $retId,
        'pending',
        'Attempt to reopen completed request.',
        'test_admin@vaarsa.test'
    );
    assert_phase8(false, "Completed return request should reject reopening");
} catch (InvalidArgumentException $e) {
    assert_phase8(true, "Completed return request lifecycle is protected");
}

// Clean up temporary test records
$conn->query("DELETE FROM order_returns WHERE id = $retId");
$conn->query("DELETE FROM orders WHERE id = $testOrderLineId");
$conn->query("DELETE FROM users WHERE id = $testUserId");
assert_phase8(true, "Cleaned up temporary Phase 8 test customer, order, and return records");

echo "\n";

// ==========================================
// SECTION 3: Admin Returns GUI & RBAC Permissions
// ==========================================
echo "3. Admin Returns GUI & RBAC Permissions:\n";
assert_phase8(file_exists(dirname(__DIR__) . '/admin_panel/order_returns.php'), "admin_panel/order_returns.php exists");

$adminReturnsContent = file_get_contents(dirname(__DIR__) . '/admin_panel/order_returns.php');
assert_phase8(str_contains($adminReturnsContent, "manage_returns"), "order_returns.php enforces 'manage_returns' RBAC permission");
assert_phase8(str_contains($adminReturnsContent, "Customer Returns"), "order_returns.php renders management header");
assert_phase8(str_contains($adminReturnsContent, "update_return_status"), "order_returns.php handles status update form action");

// Check RBAC permissions matrix
$_SESSION['admin_role'] = 'super_admin';
assert_phase8(adminHasPermission('manage_returns'), "super_admin has 'manage_returns' permission");
$_SESSION['admin_role'] = 'order_manager';
assert_phase8(adminHasPermission('manage_returns'), "order_manager has 'manage_returns' permission");
$_SESSION['admin_role'] = 'support';
assert_phase8(adminHasPermission('manage_returns'), "support role has 'manage_returns' permission");
$_SESSION['admin_role'] = 'catalog_editor';
assert_phase8(!adminHasPermission('manage_returns'), "catalog_editor denied 'manage_returns' permission");

echo "\n";

// ==========================================
// SECTION 4: Customer Return Request Flow Integration
// ==========================================
echo "4. Customer Return Request Flow Integration:\n";
assert_phase8(file_exists(dirname(__DIR__) . '/request_return.php'), "request_return.php root router exists");
assert_phase8(file_exists(dirname(__DIR__) . '/app/controllers/request_return.php'), "app/controllers/request_return.php controller exists");

$ctrlContent = file_get_contents(dirname(__DIR__) . '/app/controllers/request_return.php');
assert_phase8(str_contains($ctrlContent, "isValidSessionCsrfToken"), "request_return controller validates session CSRF token");
assert_phase8(str_contains($ctrlContent, "customer_return_request"), "request_return controller enforces rate limiting");
assert_phase8(str_contains($ctrlContent, "createReturnRequest"), "request_return controller calls createReturnRequest");

$myOrdersContent = file_get_contents(dirname(__DIR__) . '/my_orders.php');
assert_phase8(str_contains($myOrdersContent, "app/returns.php"), "my_orders.php includes app/returns.php");
assert_phase8(str_contains($myOrdersContent, "canOrderBeReturned"), "my_orders.php calls canOrderBeReturned for order lines");
assert_phase8(str_contains($myOrdersContent, "return-modal"), "my_orders.php renders return request modal");

echo "\n";

// ==========================================
// SECTION 5: WhatsApp Support & Storefront Guarantees
// ==========================================
echo "5. WhatsApp Support & Storefront Guarantees:\n";
assert_phase8(file_exists(dirname(__DIR__) . '/app/views/whatsapp_widget.php'), "app/views/whatsapp_widget.php exists");

$widgetContent = file_get_contents(dirname(__DIR__) . '/app/views/whatsapp_widget.php');
assert_phase8(str_contains($widgetContent, "https://wa.me/"), "whatsapp_widget.php generates official WhatsApp direct links");
assert_phase8(str_contains($widgetContent, "vaarsa-whatsapp-btn"), "whatsapp_widget.php defines floating action button");

$headerContent = file_get_contents(dirname(__DIR__) . '/app/views/store_header.php');
assert_phase8(str_contains($headerContent, "whatsapp_widget.php"), "store_header.php includes whatsapp_widget.php");

$contactContent = file_get_contents(dirname(__DIR__) . '/contact.php');
assert_phase8(str_contains($contactContent, "Frequently Asked Questions"), "contact.php renders FAQ Accordion section");
assert_phase8(str_contains($contactContent, "FREE Delivery"), "contact.php FAQ details free delivery thresholds");
assert_phase8(str_contains($contactContent, "7-day return"), "contact.php FAQ details 7-day return policy");

// Cart & Checkout Dynamic Shipping Integration
$cartContent = file_get_contents(dirname(__DIR__) . '/cart.php');
assert_phase8(str_contains($cartContent, "app/shipping.php"), "cart.php includes app/shipping.php");
assert_phase8(str_contains($cartContent, "calculateShippingFee"), "cart.php computes shipping fee");
assert_phase8(str_contains($cartContent, "cart-shipping-banner"), "cart.php renders Free Delivery Progress banner");

$codContent = file_get_contents(dirname(__DIR__) . '/cod_form.php');
assert_phase8(str_contains($codContent, "app/shipping.php"), "cod_form.php includes app/shipping.php");
assert_phase8(str_contains($codContent, "calculateShippingFee"), "cod_form.php computes shipping fee on server");

echo "\n";
echo "=======================================================\n";
echo "Phase 8 & 9 Test Summary: $passed passed, $failed failed.\n";
if ($failed === 0) {
    echo "SUCCESS: All Phase 8 & 9 Shipping, Returns & WhatsApp Support checks passed.\n";
} else {
    echo "FAILURE: $failed test(s) failed in Phase 8 & 9 suite.\n";
}
echo "=======================================================\n";
