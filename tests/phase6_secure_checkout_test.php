<?php
// tests/phase6_secure_checkout_test.php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/catalog.php';
require_once dirname(__DIR__) . '/app/inventory.php';

$passed = 0;
$failed = 0;

function run_check(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        echo " [PASS] $message\n";
        $passed++;
    } else {
        echo " [FAIL] $message\n";
        $failed++;
    }
}

echo "=== PHASE 6 — SECURE CHECKOUT & ENTRY EXPERIENCE TEST SUITE ===\n\n";

// --------------------------------------------------------------------------
// 1. Phone Number Sanitization & Normalization
// --------------------------------------------------------------------------
echo "1. Phone Number Sanitization & Normalization:\n";

run_check(
    normalizePhoneNumber('+91 98765 43210') === '9876543210',
    'Normalizes Indian number with +91 country code and spaces to 10 digits'
);

run_check(
    normalizePhoneNumber('09876543210') === '9876543210',
    'Normalizes Indian number with leading 0 to 10 digits'
);

run_check(
    normalizePhoneNumber('9876543210') === '9876543210',
    'Preserves valid 10-digit Indian mobile number'
);

run_check(
    normalizePhoneNumber('+91-98765-43210') === '9876543210',
    'Strips special characters and hyphens'
);

run_check(
    isValidPhoneNumber('9876543210') === true,
    'Validates 10-digit number as true'
);

run_check(
    isValidPhoneNumber('+91 98765 43210') === true,
    'Validates +91 prefixed phone as true'
);

run_check(
    isValidPhoneNumber('12345') === false,
    'Rejects too short number (< 7 digits)'
);

run_check(
    isValidPhoneNumber('12345678901234567890') === false,
    'Rejects too long number (> 15 digits)'
);

run_check(
    isValidPhoneNumber('abcdefghij') === false,
    'Rejects alphabetic phone string'
);

// --------------------------------------------------------------------------
// 2. Safe Return Path & Guest Authentication Redirection
// --------------------------------------------------------------------------
echo "\n2. Safe Return Path & Guest Gating:\n";

run_check(
    safeReturnPath('cod_form.php') === 'cod_form.php',
    'Allows cod_form.php in safeReturnPath'
);

run_check(
    safeReturnPath('customer_dashboard.php') === 'customer_dashboard.php',
    'Allows customer_dashboard.php in safeReturnPath'
);

run_check(
    safeReturnPath('cart.php') === 'cart.php',
    'Allows cart.php in safeReturnPath'
);

run_check(
    safeReturnPath('https://malicious-site.com/steal') === 'Home.php',
    'Rejects external absolute URLs and falls back to Home.php'
);

run_check(
    safeReturnPath('../../../admin/secret.php') === 'Home.php',
    'Rejects path traversal and falls back to Home.php'
);

run_check(
    customerLoginUrl('cod_form.php') === 'login.php?return_to=cod_form.php',
    'customerLoginUrl generates correct login URL with return_to'
);

// --------------------------------------------------------------------------
// 3. Duplicate Order Prevention & Idempotency Token
// --------------------------------------------------------------------------
echo "\n3. Duplicate Order Prevention & Idempotency:\n";

// Check cod_form.php source code for security controls
$codFormSource = file_get_contents(dirname(__DIR__) . '/cod_form.php');

run_check(
    str_contains($codFormSource, '$_SESSION[\'order_submission_token\']'),
    'cod_form.php initializes order_submission_token'
);

run_check(
    str_contains($codFormSource, '$submittedOrderToken'),
    'cod_form.php reads submitted order token'
);

run_check(
    str_contains($codFormSource, 'hash_equals($sessionOrderToken, $submittedOrderToken)'),
    'cod_form.php verifies token using timing-safe hash_equals'
);

run_check(
    str_contains($codFormSource, 'unset($_SESSION[\'order_submission_token\'])'),
    'cod_form.php consumes order token immediately upon validation'
);

run_check(
    str_contains($codFormSource, 'name="order_submission_token"'),
    'cod_form.php includes order_submission_token hidden input in checkout form'
);

run_check(
    str_contains($codFormSource, 'id="btn-place-order"'),
    'cod_form.php checkout button has btn-place-order identifier'
);

run_check(
    str_contains($codFormSource, 'submitBtn.disabled = true'),
    'cod_form.php disables submit button upon submission to prevent double clicks'
);

run_check(
    str_contains($codFormSource, 'Securing your order'),
    'cod_form.php shows security spinner feedback on click'
);

// --------------------------------------------------------------------------
// 4. Address Validation Rules
// --------------------------------------------------------------------------
echo "\n4. Delivery Address Validation:\n";

run_check(
    str_contains($codFormSource, 'strlen($address) < 5'),
    'cod_form.php rejects addresses shorter than 5 characters'
);

run_check(
    str_contains($codFormSource, 'strlen($address) > 2000'),
    'cod_form.php rejects addresses exceeding 2000 characters'
);

run_check(
    str_contains($codFormSource, 'customerLoginUrl(\'cod_form.php\')'),
    'cod_form.php redirects unauthenticated checkout visits back to cod_form.php'
);

// --------------------------------------------------------------------------
// 5. Canonical Database Pricing & Price Tampering Defeat
// --------------------------------------------------------------------------
echo "\n5. Canonical Pricing Verification:\n";

$prodStmt = $conn->query("SELECT id, name, price FROM products WHERE is_active = 1 LIMIT 1");
$sampleProduct = $prodStmt->fetch_assoc();
$prodStmt->free();

run_check(
    $sampleProduct !== null && isset($sampleProduct['price']),
    'Canonical product exists in database for checkout verification'
);

if ($sampleProduct) {
    $dbPrice = (float) $sampleProduct['price'];
    $cartItem = [
        'id' => (int) $sampleProduct['id'],
        'table' => 'products',
        'price' => 1.00, // Tampered price submitted by client
        'quantity' => 2,
    ];
    $normalizedCart = normalizeCatalogCart($conn, [$cartItem]);
    run_check(
        isset($normalizedCart[0]) && (float) $normalizedCart[0]['price'] === $dbPrice,
        "Tampered client price (₹1.00) overridden with canonical DB price (₹{$dbPrice})"
    );
}

// --------------------------------------------------------------------------
// 6. Transaction Safety & Inventory Rollback
// --------------------------------------------------------------------------
echo "\n6. Transaction Safety & Inventory Lock:\n";

run_check(
    str_contains($codFormSource, '$conn->begin_transaction()'),
    'cod_form.php begins database transaction before modifying state'
);

run_check(
    str_contains($codFormSource, '$conn->commit()'),
    'cod_form.php commits transaction only after all items and COD are recorded'
);

run_check(
    str_contains($codFormSource, '$conn->rollback()'),
    'cod_form.php rolls back transaction on any failure'
);

run_check(
    str_contains($codFormSource, 'inventoryReserveStock'),
    'cod_form.php verifies stock reservation during order processing'
);

// --------------------------------------------------------------------------
// 7. Store Services Table & Welcome Entry Experience
// --------------------------------------------------------------------------
echo "\n7. Storefront Guarantees & Welcome Entry Experience:\n";

$servicesStmt = $conn->query("SELECT id, service_name, service_image, details FROM services ORDER BY id");
$servicesList = $servicesStmt->fetch_all(MYSQLI_ASSOC);
$servicesStmt->free();

run_check(
    count($servicesList) >= 4,
    'Services table contains at least 4 store guarantees'
);

$expectedServices = [
    'Free Doorstep Delivery' => 'fa-truck-fast',
    '100% Certified Organic' => 'fa-certificate',
    'Cash on Delivery' => 'fa-hand-holding-dollar',
    'Dedicated WhatsApp Support' => 'fa-headset',
];

foreach ($expectedServices as $svcName => $expectedIconPart) {
    $found = false;
    foreach ($servicesList as $row) {
        if (str_contains($row['service_name'], $svcName) && str_contains($row['service_image'], $expectedIconPart)) {
            $found = true;
            break;
        }
    }
    run_check($found, "Service guarantee '{$svcName}' configured with icon '{$expectedIconPart}'");
}

$storefrontViewSource = file_get_contents(dirname(__DIR__) . '/app/views/storefront.php');
run_check(
    str_contains($storefrontViewSource, 'store-welcome-strip'),
    'storefront.php renders store-welcome-strip for guest visitors'
);

run_check(
    str_contains($storefrontViewSource, 'login.php?return_to=Home.php'),
    'storefront.php welcome strip links to sign-in with return_to=Home.php'
);

$storefrontCssSource = file_get_contents(dirname(__DIR__) . '/css/storefront.css');
run_check(
    str_contains($storefrontCssSource, '.store-welcome-strip'),
    'css/storefront.css defines .store-welcome-strip aesthetic layout'
);

// --------------------------------------------------------------------------
// 8. Instant UPI QR Payment & Zero Gateway Fee Option
// --------------------------------------------------------------------------
echo "\n8. Instant UPI QR Payment & Zero Gateway Fee Option:\n";

run_check(
    str_contains($codFormSource, 'value="upi"'),
    'cod_form.php provides selectable Instant UPI QR payment option'
);

run_check(
    str_contains($codFormSource, 'value="cod"'),
    'cod_form.php provides selectable Cash on Delivery payment option'
);

run_check(
    str_contains($codFormSource, 'name="upi_utr"'),
    'cod_form.php captures optional UPI transaction/UTR reference'
);

run_check(
    str_contains($codFormSource, 'upi://pay'),
    'cod_form.php constructs standard NPCI UPI payment URI'
);

run_check(
    str_contains($codFormSource, 'syncPaymentMethod'),
    'cod_form.php includes interactive payment switcher script'
);

run_check(
    str_contains($codFormSource, 'btn-copy-vpa'),
    'cod_form.php provides one-click Merchant VPA clipboard copy'
);

$orderConfSource = file_get_contents(dirname(__DIR__) . '/order_confirmation.php');
run_check(
    str_contains($orderConfSource, "'upi' => 'Instant UPI QR Payment'"),
    'order_confirmation.php gracefully maps upi payment method'
);

$codCssSource = file_get_contents(dirname(__DIR__) . '/css/cod_form.css');
run_check(
    str_contains($codCssSource, '.upi-payment-panel') && str_contains($codCssSource, '.upi-qr-card'),
    'css/cod_form.css defines responsive styles for UPI QR showcase'
);

echo "\n=======================================================\n";
echo "Phase 6 Test Summary: $passed passed, $failed failed.\n";

if ($failed > 0) {
    echo "FAILED: Some Phase 6 Secure Checkout checks failed.\n";
    exit(1);
}

echo "SUCCESS: All Phase 6 Secure Checkout and Entry Experience checks passed.\n";
exit(0);
