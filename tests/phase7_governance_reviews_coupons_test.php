<?php
/**
 * Phase 7 Governance, Profit Analytics, Customer Reviews & Coupons Automated Test Suite
 *
 * Verifies:
 * 1. Subsystem 1: Role-Based Admin Governance, Staff Directory & System Health / SQL Backup
 * 2. Subsystem 2: Advanced Sales, Profit & Margin Analytics (Revenue, COGS, Profit, Margin %, AOV, MoM Growth)
 * 3. Subsystem 3: Customer Star Ratings, Reviews Moderation, and Promotional Discount Coupon Engine
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';
require_once dirname(__DIR__) . '/app/reviews.php';
require_once dirname(__DIR__) . '/app/coupons.php';

$passedCount = 0;
$failedCount = 0;

function assert_phase7(bool $condition, string $message): void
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

echo "=== PHASE 7 — GOVERNANCE, PROFIT ANALYTICS, REVIEWS & COUPONS TEST SUITE ===\n\n";

// =========================================================================
// SECTION 1: Role-Based Admin Governance & System Health / Backup
// =========================================================================
echo "1. Role-Based Admin Governance & System Health Schema:\n";

// Check admin table columns
$adminCols = [];
$res = $conn->query("SHOW COLUMNS FROM admin");
while ($r = $res->fetch_assoc()) {
    $adminCols[$r['Field']] = $r;
}
assert_phase7(isset($adminCols['role']), "admin table contains 'role' column");
assert_phase7(isset($adminCols['name']), "admin table contains 'name' column");
assert_phase7(isset($adminCols['is_active']), "admin table contains 'is_active' column");
assert_phase7(isset($adminCols['last_login_at']), "admin table contains 'last_login_at' column");

// Role and Permission Matrix Tests
echo "\n2. Admin RBAC Permissions Matrix:\n";
$_SESSION['admin_role'] = 'super_admin';
assert_phase7(adminCurrentRole() === 'super_admin', "adminCurrentRole detects 'super_admin'");
assert_phase7(adminHasPermission('manage_admins'), "super_admin has 'manage_admins' permission");
assert_phase7(adminHasPermission('system_backup'), "super_admin has 'system_backup' permission");
assert_phase7(adminHasPermission('edit_catalog'), "super_admin has 'edit_catalog' permission");

$_SESSION['admin_role'] = 'catalog_editor';
assert_phase7(adminCurrentRole() === 'catalog_editor', "adminCurrentRole detects 'catalog_editor'");
assert_phase7(adminHasPermission('edit_catalog'), "catalog_editor has 'edit_catalog' permission");
assert_phase7(adminHasPermission('manage_content'), "catalog_editor has 'manage_content' permission");
assert_phase7(!adminHasPermission('manage_admins'), "catalog_editor is denied 'manage_admins' permission");
assert_phase7(!adminHasPermission('system_backup'), "catalog_editor is denied 'system_backup' permission");

$_SESSION['admin_role'] = 'order_manager';
assert_phase7(adminHasPermission('view_orders'), "order_manager has 'view_orders' permission");
assert_phase7(adminHasPermission('update_orders'), "order_manager has 'update_orders' permission");
assert_phase7(adminHasPermission('manage_inventory'), "order_manager has 'manage_inventory' permission");
assert_phase7(!adminHasPermission('manage_admins'), "order_manager is denied 'manage_admins' permission");

$_SESSION['admin_role'] = 'support';
assert_phase7(adminHasPermission('view_orders'), "support has 'view_orders' permission");
assert_phase7(adminHasPermission('view_messages'), "support has 'view_messages' permission");
assert_phase7(!adminHasPermission('edit_catalog'), "support is denied 'edit_catalog' permission");
assert_phase7(!adminHasPermission('system_backup'), "support is denied 'system_backup' permission");

// Reset session
unset($_SESSION['admin_role']);

// Check Admin Users and System Health Files
echo "\n3. Admin Staff & System Health GUI Files:\n";
$adminUsersFile = dirname(__DIR__) . '/admin_panel/admin_users.php';
assert_phase7(file_exists($adminUsersFile), "admin_panel/admin_users.php exists");
$adminUsersContent = file_get_contents($adminUsersFile);
assert_phase7(str_contains($adminUsersContent, "adminRequirePermission('manage_admins'"), "admin_users.php strictly enforces 'manage_admins' permission");
assert_phase7(str_contains($adminUsersContent, "csrf_token"), "admin_users.php enforces CSRF protection");

$sysHealthFile = dirname(__DIR__) . '/admin_panel/system_health.php';
assert_phase7(file_exists($sysHealthFile), "admin_panel/system_health.php exists");
$sysHealthContent = file_get_contents($sysHealthFile);
assert_phase7(str_contains($sysHealthContent, "adminRequirePermission('system_health'"), "system_health.php strictly enforces 'system_health' permission");
assert_phase7(str_contains($sysHealthContent, "action=download_backup"), "system_health.php provides 1-click database backup export");
assert_phase7(str_contains($sysHealthContent, "disk_free_space"), "system_health.php monitors server disk storage");

// =========================================================================
// SECTION 2: Advanced Sales, Profit & Margin Analytics
// =========================================================================
echo "\n4. Advanced Profit & Margin Analytics Engine:\n";

// Verify unit_cost integrity in products table
$prodCostRes = $conn->query("SELECT id, name, price, unit_cost FROM products WHERE is_active = 1 LIMIT 5");
$allCostsValid = true;
$rowCount = 0;
while ($p = $prodCostRes->fetch_assoc()) {
    $rowCount++;
    if ($p['unit_cost'] === null || (float)$p['unit_cost'] <= 0 || (float)$p['unit_cost'] > (float)$p['price']) {
        $allCostsValid = false;
    }
}
assert_phase7($rowCount > 0 && $allCostsValid, "Products have valid realistic wholesale unit_cost <= price");

// Verify reports.php analytics integration
$reportsFile = dirname(__DIR__) . '/admin_panel/reports.php';
assert_phase7(file_exists($reportsFile), "admin_panel/reports.php exists");
$reportsContent = file_get_contents($reportsFile);
assert_phase7(str_contains($reportsContent, "Gross Sales Revenue"), "reports.php renders Gross Sales Revenue metric");
assert_phase7(str_contains($reportsContent, "Cost of Goods Sold (COGS)"), "reports.php renders Cost of Goods Sold (COGS) metric");
assert_phase7(str_contains($reportsContent, "Estimated Gross Profit"), "reports.php renders Gross Profit metric");
assert_phase7(str_contains($reportsContent, "Gross Profit Margin"), "reports.php renders Gross Profit Margin % metric");
assert_phase7(str_contains($reportsContent, "Average Order Value (AOV)"), "reports.php renders Average Order Value (AOV) metric");
assert_phase7(str_contains($reportsContent, "Month-over-Month Growth"), "reports.php renders MoM Growth Comparison metric");
assert_phase7(str_contains($reportsContent, "Product Sales &amp; Margin Breakdown") || str_contains($reportsContent, "Product Sales & Margin Breakdown"), "reports.php includes Product Category / Margin Breakdown table");

// =========================================================================
// SECTION 3: Customer Star Ratings, Reviews & Moderation
// =========================================================================
echo "\n5. Customer Star Ratings & Verified Reviews System:\n";

assert_phase7(reviewSchemaAvailable($conn), "reviewSchemaAvailable reports true");

// Create an isolated test customer so the suite works with an empty database.
$testUsername = 'phase7-user-' . bin2hex(random_bytes(6));
$testEmail = $testUsername . '@example.invalid';
$testPasswordHash = password_hash('Phase7TestPass!1', PASSWORD_DEFAULT);
$testUserInsert = $conn->prepare(
    "INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 1)"
);
$testUserInsert->bind_param('sss', $testUsername, $testEmail, $testPasswordHash);
$testUserInsert->execute();
$testUserId = (int) $testUserInsert->insert_id;
$testUserInsert->close();
$testProdId = 1;
$testOrderId = random_int(800000000, 899999999);

// Clean any previous test reviews for this user & product
$conn->query("DELETE FROM product_reviews WHERE user_id = $testUserId AND product_id = $testProdId");

// Check eligibility before purchase, then seed a verified test purchase.
assert_phase7(!canUserReviewProduct($conn, $testUserId, $testProdId), "canUserReviewProduct blocks unverified customer with no order history");
$conn->query("
    INSERT INTO orders (order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method, payment_status, fulfillment_status, order_date, quantity)
    VALUES ($testOrderId, $testUserId, $testProdId, 'products', $testProdId, 230.00, 'cod', 'completed', 'delivered', NOW(), 1)
");

// Now customer is eligible
assert_phase7(canUserReviewProduct($conn, $testUserId, $testProdId), "canUserReviewProduct authorizes verified purchaser with order history");

// Submit review
$revRes = submitProductReview($conn, $testUserId, $testProdId, 5, 'Exceptional Pure Turmeric', 'The aroma and rich natural color are completely authentic. Highly recommended for daily cooking!');
assert_phase7($revRes['success'] === true && $revRes['review_id'] > 0, "submitProductReview successfully persists 5-star review (ID: " . ($revRes['review_id'] ?? 0) . ")");

// Verify duplicate prevention
$dupRes = submitProductReview($conn, $testUserId, $testProdId, 4, 'Trying to submit again', 'This should be blocked as a duplicate.');
assert_phase7($dupRes['success'] === false, "Duplicate review for same product is blocked");

// Verify getProductReviewsSummary
$summary = getProductReviewsSummary($conn, $testProdId);
assert_phase7($summary['total_reviews'] >= 1, "getProductReviewsSummary reflects submitted review (total: {$summary['total_reviews']})");
assert_phase7($summary['avg_rating'] >= 4.0, "getProductReviewsSummary calculates accurate average rating ({$summary['avg_rating']})");

// Verify review moderation GUI
$adminReviewsFile = dirname(__DIR__) . '/admin_panel/reviews.php';
assert_phase7(file_exists($adminReviewsFile), "admin_panel/reviews.php exists");
$adminReviewsContent = file_get_contents($adminReviewsFile);
assert_phase7(str_contains($adminReviewsContent, "Reviews") && str_contains($adminReviewsContent, "Moderation"), "reviews.php renders review moderation interface");
assert_phase7(str_contains($adminReviewsContent, "moderateReviewStatus") || str_contains($adminReviewsContent, "new_status"), "reviews.php supports review status approval and moderation");

// Clean up test order and review records.
$conn->query("DELETE FROM orders WHERE user_id = $testUserId AND order_id = $testOrderId");
$conn->query("DELETE FROM product_reviews WHERE user_id = $testUserId AND product_id = $testProdId");

// =========================================================================
// SECTION 4: Promotional Discount Coupons Engine
// =========================================================================
echo "\n6. Promotional Discount Coupon Engine:\n";

assert_phase7(couponSchemaAvailable($conn), "couponSchemaAvailable reports true");

$testCode10 = 'TEST10' . strtoupper(bin2hex(random_bytes(4)));
$testCode50 = 'TEST50' . strtoupper(bin2hex(random_bytes(4)));
$couponInsert = $conn->prepare(
    "INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_discount_amount, max_uses, used_count, is_active)
     VALUES (?, 'CI percentage test', 'percentage', 10.00, 0.00, 0.00, 0, 0, 1),
            (?, 'CI fixed test', 'fixed', 50.00, 300.00, NULL, 0, 0, 1)"
);
$couponInsert->bind_param('ss', $testCode10, $testCode50);
$couponInsert->execute();
$couponInsert->close();

// Test coupon retrieval
$c10 = getCouponByCode($conn, $testCode10);
assert_phase7($c10 !== null && $c10['discount_type'] === 'percentage', "getCouponByCode retrieves the active percentage test coupon");

$c50 = getCouponByCode($conn, $testCode50);
assert_phase7($c50 !== null && $c50['discount_type'] === 'fixed', "getCouponByCode retrieves the active fixed test coupon");

// Validation: minimum order amount check
$subLow = 150.00;
$valLow = validateCouponDiscount($conn, $testCode50, $subLow);
assert_phase7($valLow['valid'] === false && str_contains($valLow['error'], 'minimum order'), "Fixed test coupon rejects an order below its ₹300 minimum");

// Validation: eligible order
$subGood = 500.00;
$valGood = validateCouponDiscount($conn, $testCode50, $subGood);
assert_phase7($valGood['valid'] === true && (float)$valGood['discount_amount'] === 50.00 && (float)$valGood['final_total'] === 450.00, "Fixed test coupon applies ₹50 on a ₹500 order");

// Validation: percentage coupon with cap
$valPerc = validateCouponDiscount($conn, $testCode10, 1000.00);
assert_phase7($valPerc['valid'] === true && (float)$valPerc['discount_amount'] === 100.00 && (float)$valPerc['final_total'] === 900.00, "Percentage test coupon calculates 10% off a ₹1000 order");

// Test applyCouponToOrder recording
$testCouponId = (int)$c10['id'];
$initialUsed = (int)$c10['used_count'];
$redeemed = applyCouponToOrder($conn, $testCouponId, $testUserId, 'TEST-ORD-999992', 100.00, 1000.00);
assert_phase7($redeemed, "applyCouponToOrder records redemption in coupon_redemptions table");

$c10After = getCouponByCode($conn, $testCode10);
assert_phase7((int)$c10After['used_count'] === $initialUsed + 1, "applyCouponToOrder increments coupon used_count");

// Clean up redemption test record
$conn->query("DELETE FROM coupon_redemptions WHERE user_id = $testUserId AND order_reference = 'TEST-ORD-999992'");
$couponDelete = $conn->prepare("DELETE FROM coupons WHERE code IN (?, ?)");
$couponDelete->bind_param('ss', $testCode10, $testCode50);
$couponDelete->execute();
$couponDelete->close();
$conn->query("DELETE FROM users WHERE id = $testUserId");

// Verify Coupons Admin GUI
$adminCouponsFile = dirname(__DIR__) . '/admin_panel/coupons.php';
assert_phase7(file_exists($adminCouponsFile), "admin_panel/coupons.php exists");
$adminCouponsContent = file_get_contents($adminCouponsFile);
assert_phase7(str_contains($adminCouponsContent, "Promotional Discount Coupons"), "coupons.php renders coupon campaign manager");
assert_phase7(str_contains($adminCouponsContent, "create_coupon"), "coupons.php supports creating new coupon codes");

// Verify Storefront & Cart Integration
echo "\n7. Storefront & Cart / Checkout Integration:\n";
$cartFile = dirname(__DIR__) . '/cart.php';
$cartContent = file_get_contents($cartFile);
assert_phase7(str_contains($cartContent, "app/coupons.php"), "cart.php includes coupons engine");
assert_phase7(str_contains($cartContent, "apply_coupon"), "cart.php handles coupon code submission");
assert_phase7(str_contains($cartContent, "remove_coupon"), "cart.php handles coupon code removal");

$codFormFile = dirname(__DIR__) . '/cod_form.php';
$codFormContent = file_get_contents($codFormFile);
assert_phase7(str_contains($codFormContent, "app/coupons.php"), "cod_form.php includes coupons engine");
assert_phase7(str_contains($codFormContent, "applyCouponToOrder"), "cod_form.php logs coupon redemption on checkout");

$shoppingFile = dirname(__DIR__) . '/shopping.php';
$shoppingContent = file_get_contents($shoppingFile);
assert_phase7(str_contains($shoppingContent, "product-rating-badge"), "shopping.php displays customer star rating badge on product cards");

$customerDashFile = dirname(__DIR__) . '/customer_dashboard.php';
$customerDashContent = file_get_contents($customerDashFile);
assert_phase7(str_contains($customerDashContent, "review-modal"), "customer_dashboard.php includes verified customer review modal");
assert_phase7(str_contains($customerDashContent, "submit_review.php"), "customer_dashboard.php routes review submissions through verified review controller");

// =========================================================================
// SUMMARY
// =========================================================================
echo "\n=======================================================\n";
echo "Phase 7 Test Summary: $passedCount passed, $failedCount failed.\n";
if ($failedCount === 0) {
    echo "SUCCESS: All Phase 7 Governance, Profit Analytics, Reviews & Coupons checks passed.\n";
} else {
    echo "FAILURE: One or more Phase 7 checks failed.\n";
    exit(1);
}
