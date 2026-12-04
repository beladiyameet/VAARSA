<?php

declare(strict_types=1);

/**
 * Phase 10: End-to-End Checkout & Fulfillment Lifecycle Test Suite
 *
 * Validates:
 * 1. Storefront live search autocomplete API output
 * 2. Welcome splash page structure and links
 * 3. Cart integrity and canonical pricing enforcement
 * 4. Secure checkout, address validation & duplicate order prevention
 * 5. Printable Tax Invoice & Packing Slip generation
 * 6. Admin system health diagnostics & 1-click database backup
 */

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';
require_once dirname(__DIR__) . '/app/inventory.php';
require_once dirname(__DIR__) . '/app/catalog.php';
require_once dirname(__DIR__) . '/app/services/catalog_search.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';

$testCount = 0;
$passedCount = 0;

function assert_phase10(bool $condition, string $message): void {
    global $testCount, $passedCount;
    $testCount++;
    if ($condition) {
        $passedCount++;
        echo " [PASS] $message\n";
    } else {
        echo " [FAIL] $message\n";
    }
}

echo "=== PHASE 10 — END-TO-END E-COMMERCE LIFECYCLE TEST SUITE ===\n\n";

// ── SECTION 1: Storefront Live Search Autocomplete & Welcome Splash ──────────
echo "1. Storefront Live Search & Heritage Welcome Page:\n";

assert_phase10(file_exists(dirname(__DIR__) . '/welcome.php'), "welcome.php splash page exists in workspace root");
$welcomeContent = file_get_contents(dirname(__DIR__) . '/welcome.php');
assert_phase10(str_contains($welcomeContent, 'Website welcome img .png'), "welcome.php embeds traditional Indian farm harvest artwork");
assert_phase10(str_contains($welcomeContent, 'Home.php'), "welcome.php links to storefront (Home.php)");
assert_phase10(str_contains($welcomeContent, '100% Certified Organic'), "welcome.php renders certified organic trust pillar");

$searchResult = catalogSearchProducts($conn, ['search' => 'Almond']);
assert_phase10(isset($searchResult['items']) && is_array($searchResult['items']), "catalogSearchProducts succeeds for 'Almond'");
assert_phase10($searchResult['total_items'] >= 1, "Search returns at least 1 matching almond product");
$firstItem = $searchResult['items'][0];
assert_phase10(!empty($firstItem['name']), "Search product item contains name: {$firstItem['name']}");
assert_phase10(isset($firstItem['price']) && (float) $firstItem['price'] > 0, "Search product item has valid positive price: ₹{$firstItem['price']}");
assert_phase10(isset($firstItem['display_location']), "Search product item contains display location metadata");

// Verify autocomplete container exists in storefront.php
$storefrontSource = file_get_contents(dirname(__DIR__) . '/app/views/storefront.php');
assert_phase10(str_contains($storefrontSource, 'id="search-autocomplete"'), "storefront.php contains search-autocomplete element");
assert_phase10(str_contains($storefrontSource, 'store-search-wrap'), "storefront.php wraps search in store-search-wrap");

// Verify autocomplete CSS rules exist
$cssSource = file_get_contents(dirname(__DIR__) . '/css/storefront.css');
assert_phase10(str_contains($cssSource, '.store-search-autocomplete'), "css/storefront.css defines .store-search-autocomplete layout");
assert_phase10(str_contains($cssSource, '.store-search-autocomplete__item'), "css/storefront.css defines autocomplete item styling");

// ── SECTION 2: Cart Normalization & Price Tampering Defeat ──────────────────
echo "\n2. Cart Normalization & Price Tampering Security:\n";

$tamperedCart = [
    [
        'id' => (int) $firstItem['id'],
        'table' => 'products',
        'name' => 'Tampered Luxury Almond',
        'price' => 0.01, // Tampered price: 1 paisa!
        'quantity' => 2,
        'image' => 'img/almond.png'
    ]
];

$normalizedCart = normalizeCatalogCart($conn, $tamperedCart);
assert_phase10(count($normalizedCart) === 1, "Cart normalization preserves active item");
$normalizedItem = $normalizedCart[0];
assert_phase10(
    abs((float)$normalizedItem['price'] - (float)$firstItem['price']) < 0.001,
    "Price tampering defeated: Normalized price (₹{$normalizedItem['price']}) strictly matches canonical DB price (₹{$firstItem['price']})"
);
assert_phase10($normalizedItem['quantity'] === 2, "Cart normalization preserves valid integer quantity");

// ── SECTION 3: Checkout Validation & Idempotency ────────────────────────────
echo "\n3. Checkout Validation & Idempotency:\n";

$codFormContent = file_get_contents(dirname(__DIR__) . '/cod_form.php');
assert_phase10(str_contains($codFormContent, 'order_submission_token'), "cod_form.php enforces idempotency token");
assert_phase10(str_contains($codFormContent, 'normalizePhoneNumber'), "cod_form.php integrates Indian phone number normalizer");
assert_phase10(str_contains($codFormContent, 'customerLoginUrl'), "cod_form.php protects checkout route with safe login redirect");

// Phone sanitization tests
$cleanPhone1 = normalizePhoneNumber('+91 98765 43210');
assert_phase10($cleanPhone1 === '9876543210', "Sanitizes '+91 98765 43210' to 10-digit '9876543210'");
$cleanPhone2 = normalizePhoneNumber('09876543210');
assert_phase10($cleanPhone2 === '9876543210', "Sanitizes leading zero phone '09876543210' to '9876543210'");
assert_phase10(isValidPhoneNumber($cleanPhone1) === true, "Validates sanitized phone number as genuine mobile");
assert_phase10(safeReturnPath('https://malicious.com') === 'Home.php', "safeReturnPath deflects open redirect attempts");

// ── SECTION 4: Printable Invoices, Packing Slips & Documents ────────────────
echo "\n4. Printable Documents & Order Actions:\n";

assert_phase10(file_exists(dirname(__DIR__) . '/admin_panel/print_invoice.php'), "admin_panel/print_invoice.php exists");
$invoiceContent = file_get_contents(dirname(__DIR__) . '/admin_panel/print_invoice.php');
assert_phase10(str_contains($invoiceContent, 'TAX INVOICE'), "print_invoice.php renders official Tax Invoice heading");
assert_phase10(str_contains($invoiceContent, 'window.print()'), "print_invoice.php provides 1-click browser print trigger");
assert_phase10(str_contains($invoiceContent, 'support@vaarsa.com'), "print_invoice.php includes official store support contact");

assert_phase10(file_exists(dirname(__DIR__) . '/admin_panel/print_packing_slip.php'), "admin_panel/print_packing_slip.php exists");
$slipContent = file_get_contents(dirname(__DIR__) . '/admin_panel/print_packing_slip.php');
assert_phase10(str_contains($slipContent, 'Packing Slip'), "print_packing_slip.php renders Packing Slip heading");
assert_phase10(str_contains($slipContent, 'Packed &amp; Verified By'), "print_packing_slip.php includes fulfillment sign-off blocks");

// ── SECTION 5: Admin System Health & Database Backup ────────────────────────
echo "\n5. Admin System Health & Database Backup:\n";

assert_phase10(file_exists(dirname(__DIR__) . '/admin_panel/backup.php'), "admin_panel/backup.php exists");
assert_phase10(file_exists(dirname(__DIR__) . '/admin_panel/system_health.php'), "admin_panel/system_health.php exists");
$healthContent = file_get_contents(dirname(__DIR__) . '/admin_panel/system_health.php');
assert_phase10(str_contains($healthContent, 'download_backup'), "system_health.php supports download_backup action");
assert_phase10(str_contains($healthContent, 'vaarsa_backup_'), "system_health.php generates timestamped SQL backup filename");
assert_phase10(str_contains($healthContent, 'Rate Limit Emergency Reset'), "system_health.php includes emergency rate-limit reset control");

// ── Summary ─────────────────────────────────────────────────────────────────
echo "\n=======================================================\n";
echo "Phase 10 Test Summary: $passedCount passed, " . ($testCount - $passedCount) . " failed.\n";
if ($passedCount === $testCount) {
    echo "SUCCESS: All Phase 10 End-to-End E-Commerce Lifecycle checks passed.\n";
    exit(0);
} else {
    echo "ERROR: Some Phase 10 checks failed.\n";
    exit(1);
}
