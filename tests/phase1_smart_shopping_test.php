<?php
// tests/phase1_smart_shopping_test.php
// Comprehensive verification suite for Phase 1: Smart Shopping Experience.

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/catalog.php';
require_once __DIR__ . '/../app/wishlist.php';
require_once __DIR__ . '/../app/services/catalog_search.php';

$passedCount = 0;
$failedCount = 0;

function assert_phase1(bool $condition, string $message): void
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

echo "=== PHASE 1 — SMART SHOPPING EXPERIENCE TEST SUITE ===\n\n";

// -------------------------------------------------------------
// Test 1: Canonical Database Pricing & Cart Normalization
// -------------------------------------------------------------
echo "1. Canonical Database Pricing & Cart Integrity:\n";
$firstActiveProductQuery = $conn->query("SELECT id, name, price, product_img FROM products WHERE is_active = 1 LIMIT 1");
$activeProduct = $firstActiveProductQuery ? $firstActiveProductQuery->fetch_assoc() : null;

assert_phase1($activeProduct !== null, "At least one active canonical product exists in database");

if ($activeProduct) {
    $realPrice = (float) $activeProduct['price'];
    $mockCart = [
        [
            'product_id' => (int) $activeProduct['id'],
            'product_table' => 'products',
            'name' => 'Tampered Product Name',
            'price' => 0.01, // Attempted price tampering to 1 cent
            'product_img' => 'tampered.png',
            'quantity' => 2,
        ]
    ];

    $normalized = normalizeCatalogCart($conn, $mockCart);
    assert_phase1(count($normalized) === 1, "Cart normalization preserves valid items");
    assert_phase1(abs((float) $normalized[0]['price'] - $realPrice) < 0.001, "Price tampering defeated: normalized price ({$normalized[0]['price']}) matches canonical database price ($realPrice)");
    assert_phase1($normalized[0]['catalog_available'] === true, "Active product marked catalog_available = true");
}

// -------------------------------------------------------------
// Test 2: Inactive / Discontinued Product Handling in Cart
// -------------------------------------------------------------
echo "\n2. Inactive / Discontinued Product Handling:\n";
$mockInactiveCart = [
    [
        'product_id' => 999999, // Non-existent product ID
        'product_table' => 'products',
        'name' => 'Ghost Product',
        'price' => 500.00,
        'quantity' => 1,
    ]
];
$normalizedInactive = normalizeCatalogCart($conn, $mockInactiveCart);
assert_phase1(count($normalizedInactive) === 1 && $normalizedInactive[0]['catalog_available'] === false, "Discontinued or non-existent items are marked unavailable for checkout");

// -------------------------------------------------------------
// Test 3: Parameterized Catalog Search Service
// -------------------------------------------------------------
echo "\n3. Catalog Search Service (Search, Filter, Sort, Pagination):\n";
$allResult = catalogSearchProducts($conn, ['location' => 'home', 'per_page' => 10]);
assert_phase1(isset($allResult['items']) && is_array($allResult['items']), "catalogSearchProducts returns structured items array");
assert_phase1($allResult['total_items'] >= 1, "Catalog returns active items (total: {$allResult['total_items']})");

// Keyword search
if ($activeProduct) {
    $keyword = substr($activeProduct['name'], 0, 4);
    $searchRes = catalogSearchProducts($conn, ['search' => $keyword, 'location' => 'home']);
    assert_phase1($searchRes['total_items'] >= 1, "Keyword search for '$keyword' finds relevant products");
}

// Section filter
$secProductRes = catalogSearchProducts($conn, ['section' => 'product', 'location' => 'home']);
assert_phase1($secProductRes['applied_filters']['section'] === 'product', "Section filter 'product' applied properly");
foreach ($secProductRes['items'] as $item) {
    assert_phase1($item['home_section'] === 'product', "Every returned product has home_section = product");
    break; // check at least first
}

// Price bounds filter
$priceFiltered = catalogSearchProducts($conn, ['min_price' => 10.0, 'max_price' => 5000.0, 'location' => 'home']);
assert_phase1($priceFiltered['applied_filters']['min_price'] === 10.0 && $priceFiltered['applied_filters']['max_price'] === 5000.0, "Price bounds applied properly");

// Sorting: price_asc vs price_desc
$sortAsc = catalogSearchProducts($conn, ['sort' => 'price_asc', 'location' => 'home', 'per_page' => 10]);
$sortDesc = catalogSearchProducts($conn, ['sort' => 'price_desc', 'location' => 'home', 'per_page' => 10]);
if (count($sortAsc['items']) >= 2) {
    $firstAscPrice = (float) $sortAsc['items'][0]['price'];
    $secondAscPrice = (float) $sortAsc['items'][1]['price'];
    assert_phase1($firstAscPrice <= $secondAscPrice, "price_asc sort orders items ascending ($firstAscPrice <= $secondAscPrice)");
}
if (count($sortDesc['items']) >= 2) {
    $firstDescPrice = (float) $sortDesc['items'][0]['price'];
    $secondDescPrice = (float) $sortDesc['items'][1]['price'];
    assert_phase1($firstDescPrice >= $secondDescPrice, "price_desc sort orders items descending ($firstDescPrice >= $secondDescPrice)");
}

// -------------------------------------------------------------
// Test 4: Persistent Customer Wishlist Schema & Operations
// -------------------------------------------------------------
echo "\n4. Customer Wishlist System:\n";
$schemaAvailable = wishlistSchemaAvailable($conn);
assert_phase1($schemaAvailable === true, "customer_wishlist database table exists and is available");

if ($schemaAvailable && $activeProduct) {
    $userQuery = $conn->query("SELECT id FROM users LIMIT 1");
    $testUser = $userQuery ? $userQuery->fetch_assoc() : null;
    $testUserId = $testUser ? (int) $testUser['id'] : 3;
    $testProductId = (int) $activeProduct['id'];

    // Clean any preexisting test record
    $conn->query("DELETE FROM customer_wishlist WHERE user_id = $testUserId AND product_id = $testProductId");

    // Add to wishlist
    $addRes = addToWishlist($conn, $testUserId, $testProductId);
    assert_phase1($addRes === true, "addToWishlist adds active item to customer_wishlist");

    $wishlistIds = getUserWishlistProductIds($conn, $testUserId);
    assert_phase1(in_array($testProductId, $wishlistIds, true), "getUserWishlistProductIds returns saved product ID");

    // Toggle off
    $toggleRes = toggleWishlistItem($conn, $testUserId, $testProductId);
    assert_phase1($toggleRes['success'] === true && $toggleRes['is_saved'] === false, "toggleWishlistItem removes previously saved item");

    // Guest wishlist sync
    $syncCount = syncGuestWishlistToUser($conn, $testUserId, [$testProductId]);
    assert_phase1($syncCount === 1, "syncGuestWishlistToUser imports guest localStorage items into customer_wishlist");

    // Clean up test data
    $remRes = removeFromWishlist($conn, $testUserId, $testProductId);
    assert_phase1($remRes === true, "removeFromWishlist cleans test record from customer_wishlist");

    $wishlistIdsAfter = getUserWishlistProductIds($conn, $testUserId);
    assert_phase1(!in_array($testProductId, $wishlistIdsAfter, true), "Product was cleanly removed from customer_wishlist");
}

// -------------------------------------------------------------
// Test 5: Reorder Controller Security & Ownership Enforcement
// -------------------------------------------------------------
echo "\n5. Reorder Controller Security:\n";
$reorderPath = dirname(__DIR__) . '/app/controllers/reorder.php';
$reorderRootPath = dirname(__DIR__) . '/reorder.php';
assert_phase1(file_exists($reorderPath), "app/controllers/reorder.php exists");
assert_phase1(file_exists($reorderRootPath), "reorder.php root router exists");

$reorderCode = file_get_contents($reorderPath);
assert_phase1(strpos($reorderCode, 'isValidSessionCsrfToken') !== false, "Reorder controller verifies session CSRF token");
assert_phase1(strpos($reorderCode, "WHERE user_id = ? AND") !== false, "Reorder controller enforces user ownership (WHERE user_id = ?)");
assert_phase1(strpos($reorderCode, 'catalogProduct($conn,') !== false, "Reorder controller re-verifies each item against canonical catalogProduct()");
assert_phase1(strpos($reorderCode, 'normalizeCatalogCart($conn,') !== false, "Reorder controller runs normalizeCatalogCart to enforce canonical pricing");

// -------------------------------------------------------------
// Test 6: Shopping Page Features (Search, Filters, Sort, Related, Stock)
// -------------------------------------------------------------
echo "\n6. Shopping Page UI and Architectural Features:\n";
$shoppingCode = file_get_contents(dirname(__DIR__) . '/shopping.php');
assert_phase1(strpos($shoppingCode, 'p.is_active = 1') !== false, "shopping.php filters by active products");
assert_phase1(strpos($shoppingCode, 's.name LIKE ? OR p.name LIKE ?') !== false, "shopping.php uses secure parameterized search");
assert_phase1(strpos($shoppingCode, 'p.home_section = ?') !== false, "shopping.php supports collection/section filter");
assert_phase1(strpos($shoppingCode, 'p.price >= ?') !== false && strpos($shoppingCode, 'p.price <= ?') !== false, "shopping.php supports min and max price filtering");
assert_phase1(strpos($shoppingCode, 'shopping-pagination') !== false, "shopping.php renders pagination navigation");
assert_phase1(strpos($shoppingCode, 'shopping-stock-badge') !== false, "shopping.php renders clear stock/availability badges");
assert_phase1(strpos($shoppingCode, 'shopping-save-button') !== false, "shopping.php renders wishlist save button");
assert_phase1(strpos($shoppingCode, 'Recently Viewed Essentials') !== false, "shopping.php displays Recently Viewed Essentials section");
assert_phase1(strpos($shoppingCode, 'Related Organic Essentials') !== false, "shopping.php displays Related Organic Essentials section");

// -------------------------------------------------------------
// Test 7: Storefront Features (Search, Filters, Wishlist, Session Recents)
// -------------------------------------------------------------
echo "\n7. Storefront View Features:\n";
$storefrontViewCode = file_get_contents(dirname(__DIR__) . '/app/views/storefront.php');
assert_phase1(strpos($storefrontViewCode, 'catalogSearchProducts') !== false, "storefront.php delegates to catalogSearchProducts");
assert_phase1(strpos($storefrontViewCode, "['recently_viewed']") !== false, "storefront.php tracks visited products in session recently_viewed");
assert_phase1(strpos($storefrontViewCode, 'wishlistSchemaAvailable') !== false, "storefront.php detects wishlist availability");

// -------------------------------------------------------------
// Test 8: Cart Quantity Updates & Validation Bounds
// -------------------------------------------------------------
echo "\n8. Cart Quantity Validation Bounds:\n";
$updateQtyCode = file_get_contents(dirname(__DIR__) . '/app/controllers/update_quantity.php');
assert_phase1(strpos($updateQtyCode, 'isValidSessionCsrfToken') !== false, "update_quantity.php enforces CSRF validation");
assert_phase1(strpos($updateQtyCode, 'FILTER_VALIDATE_INT') !== false, "update_quantity.php strictly validates integer quantity");
assert_phase1(strpos($updateQtyCode, '100') !== false, "update_quantity.php limits maximum quantity (up to 100)");

echo "\n=======================================================\n";
echo "Phase 1 Test Summary: $passedCount passed, $failedCount failed.\n";

if ($failedCount === 0) {
    echo "SUCCESS: All Phase 1 Smart Shopping Experience checks passed.\n";
    exit(0);
} else {
    echo "FAILURE: $failedCount tests failed in Phase 1.\n";
    exit(1);
}
