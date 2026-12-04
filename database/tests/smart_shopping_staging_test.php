<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/app/services/catalog_search.php';
require_once dirname(__DIR__, 2) . '/app/wishlist.php';

$requiredDatabase = 'o_product_task4_restore_20261022';
$currentDatabase = (string) $conn->query('SELECT DATABASE()')->fetch_row()[0];
if ($currentDatabase !== $requiredDatabase) {
    throw new RuntimeException("Refusing to run: requires database '{$requiredDatabase}', found '{$currentDatabase}'.");
}

if (!wishlistSchemaAvailable($conn)) {
    throw new RuntimeException('Apply 20261025_customer_wishlist_up.sql to staging before running this test.');
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};

// Clean up any stray synthetic test users from prior runs
$conn->query("DELETE FROM users WHERE username LIKE 'smart_shop_%'");

// =========================================================================
// 1. Catalog Search & Filter Tests
// =========================================================================

// Test 1: Parameterized search by exact or partial name
$searchTurmeric = catalogSearchProducts($conn, ['search' => 'Turmeric']);
$assert(
    $searchTurmeric['total_items'] === 1 &&
    stripos((string) $searchTurmeric['items'][0]['name'], 'turmeric') !== false,
    'parameterized search by name finds exact keyword'
);

$searchAlmond = catalogSearchProducts($conn, ['search' => 'almond']);
$assert(
    $searchAlmond['total_items'] === 2,
    'parameterized case-insensitive search finds all matching items (2 almonds)'
);

$searchNonExistent = catalogSearchProducts($conn, ['search' => 'NonExistentZ99X']);
$assert(
    $searchNonExistent['total_items'] === 0 && empty($searchNonExistent['items']),
    'parameterized search for nonexistent term returns empty result cleanly'
);

// Test 2: SQL Injection safety in search query
$injectionSearch = catalogSearchProducts($conn, ['search' => "' OR '1'='1' -- "]);
$assert(
    $injectionSearch['total_items'] === 0,
    'SQL injection payload in search query is safely treated as literal parameter'
);

// Test 3: Collection / Section filter ('product' vs 'product_2')
$filterPantry = catalogSearchProducts($conn, ['section' => 'product']);
$allPantry = true;
foreach ($filterPantry['items'] as $item) {
    if ($item['home_section'] !== 'product') {
        $allPantry = false;
        break;
    }
}
$assert(
    $allPantry && $filterPantry['total_items'] === 4,
    'collection filter for product (Pantry Essentials) returns exactly 4 items'
);

$filterSweeteners = catalogSearchProducts($conn, ['section' => 'product_2']);
$allSweeteners = true;
foreach ($filterSweeteners['items'] as $item) {
    if ($item['home_section'] !== 'product_2') {
        $allSweeteners = false;
        break;
    }
}
$assert(
    $allSweeteners && $filterSweeteners['total_items'] === 3,
    'collection filter for product_2 (Sweeteners & Ghee) returns exactly 3 items'
);

// Test 4: Price range filter
$priceRangeTest = catalogSearchProducts($conn, ['min_price' => 200, 'max_price' => 300]);
$inPriceRange = true;
foreach ($priceRangeTest['items'] as $item) {
    $p = (float) $item['price'];
    if ($p < 200 || $p > 300) {
        $inPriceRange = false;
        break;
    }
}
$assert(
    $inPriceRange && $priceRangeTest['total_items'] >= 3,
    'price range filter between ₹200 and ₹300 filters catalog accurately'
);

$highPriceTest = catalogSearchProducts($conn, ['min_price' => 500]);
$assert(
    $highPriceTest['total_items'] === 1 && (float) $highPriceTest['items'][0]['price'] >= 500,
    'minimum price filter >= ₹500 isolates premium items (Gir Cow Ghee)'
);

// Test 5: Safe Server-Side Sorting
$sortPriceAsc = catalogSearchProducts($conn, ['sort' => 'price_asc', 'per_page' => 10]);
$pricesAsc = array_map(fn($i) => (float) $i['price'], $sortPriceAsc['items']);
$isAscending = true;
for ($idx = 0; $idx < count($pricesAsc) - 1; $idx++) {
    if ($pricesAsc[$idx] > $pricesAsc[$idx + 1]) {
        $isAscending = false;
        break;
    }
}
$assert($isAscending, 'sorting by price_asc delivers non-decreasing prices');

$sortPriceDesc = catalogSearchProducts($conn, ['sort' => 'price_desc', 'per_page' => 10]);
$pricesDesc = array_map(fn($i) => (float) $i['price'], $sortPriceDesc['items']);
$isDescending = true;
for ($idx = 0; $idx < count($pricesDesc) - 1; $idx++) {
    if ($pricesDesc[$idx] < $pricesDesc[$idx + 1]) {
        $isDescending = false;
        break;
    }
}
$assert($isDescending, 'sorting by price_desc delivers non-increasing prices');

$sortNameAsc = catalogSearchProducts($conn, ['sort' => 'name_asc', 'per_page' => 10]);
$names = array_map(fn($i) => strtolower((string) $i['name']), $sortNameAsc['items']);
$isAlphabetical = true;
for ($idx = 0; $idx < count($names) - 1; $idx++) {
    if (strcmp($names[$idx], $names[$idx + 1]) > 0) {
        $isAlphabetical = false;
        break;
    }
}
$assert($isAlphabetical, 'sorting by name_asc delivers alphabetical order');

// Test 6: Malformed sort key fallback
$malformedSort = catalogSearchProducts($conn, ['sort' => 'price; DROP TABLE users;']);
$assert(
    $malformedSort['applied_filters']['sort'] === 'featured',
    'malformed or injected sort parameter safely falls back to featured sort'
);

// Test 7: Pagination calculation
$page1 = catalogSearchProducts($conn, ['per_page' => 3, 'page' => 1]);
$page2 = catalogSearchProducts($conn, ['per_page' => 3, 'page' => 2]);
$page3 = catalogSearchProducts($conn, ['per_page' => 3, 'page' => 3]);

$assert(
    count($page1['items']) === 3 &&
    $page1['total_pages'] === 3 &&
    $page1['has_next'] === true &&
    $page1['has_prev'] === false,
    'page 1 pagination reflects correct slice, total pages, and navigation flags'
);
$assert(
    count($page2['items']) === 3 &&
    $page2['has_next'] === true &&
    $page2['has_prev'] === true,
    'page 2 pagination reflects middle slice with prev and next enabled'
);
$assert(
    count($page3['items']) === 1 &&
    $page3['has_next'] === false &&
    $page3['has_prev'] === true,
    'page 3 pagination reflects final slice with next disabled'
);

// Page clamping test
$clampedPage = catalogSearchProducts($conn, ['per_page' => 3, 'page' => 999]);
$assert(
    $clampedPage['current_page'] === 3,
    'out-of-bounds page request is safely clamped to maximum page'
);

// =========================================================================
// 2. Persistent Customer Wishlist Unit & Integration Tests
// =========================================================================

$baselineWishlistCount = (int) $conn->query('SELECT COUNT(*) FROM customer_wishlist')->fetch_row()[0];
$baselineUsersCount = (int) $conn->query('SELECT COUNT(*) FROM users')->fetch_row()[0];

// Create synthetic staging test user
$testUsername = 'smart_shop_' . bin2hex(random_bytes(6));
$testEmail = $testUsername . '@example.test';
$dummyHash = '$2y$10$e80yJkL54qQZ0w8vI6e4AeqYpXvS9V1M1YyV6L4e1E8u4t2n8k8ea'; // dummy bcrypt

$syntheticUserId = 0;

try {
    $insertUserStmt = $conn->prepare(
        "INSERT INTO users (username, email, password, email_verified) VALUES (?, ?, ?, 1)"
    );
    $insertUserStmt->bind_param('sss', $testUsername, $testEmail, $dummyHash);
    $insertUserStmt->execute();
    $syntheticUserId = (int) $conn->insert_id;
    $insertUserStmt->close();

    $assert($syntheticUserId > 0, 'created synthetic customer for wishlist testing');

    // Test: Add item to wishlist
    $addSuccess = addToWishlist($conn, $syntheticUserId, 1);
    $assert($addSuccess, 'addToWishlist successfully inserts item for user');

    // Test: Idempotency (adding same product again does not duplicate or throw)
    $duplicateAdd = addToWishlist($conn, $syntheticUserId, 1);
    $assert($duplicateAdd, 'addToWishlist is idempotent when item is already saved');

    // Test: Retrieve wishlist product IDs
    $savedIds = getUserWishlistProductIds($conn, $syntheticUserId);
    $assert(
        count($savedIds) === 1 && $savedIds[0] === 1,
        'getUserWishlistProductIds returns correct saved product ID list'
    );
    $assert(
        getUserWishlistCount($conn, $syntheticUserId) === 1,
        'getUserWishlistCount matches expected saved count'
    );

    // Test: Toggle wishlist item (removes item when present)
    $toggleRemove = toggleWishlistItem($conn, $syntheticUserId, 1);
    $assert(
        $toggleRemove['success'] && $toggleRemove['is_saved'] === false && $toggleRemove['count'] === 0,
        'toggleWishlistItem correctly removes already-saved item'
    );

    // Test: Toggle wishlist item (adds item when absent)
    $toggleAdd = toggleWishlistItem($conn, $syntheticUserId, 1);
    $assert(
        $toggleAdd['success'] && $toggleAdd['is_saved'] === true && $toggleAdd['count'] === 1,
        'toggleWishlistItem correctly adds absent item'
    );

    // Test: Sync guest items into user wishlist
    $syncedCount = syncGuestWishlistToUser($conn, $syntheticUserId, [2, 3, 1]); // 1 already exists, 2 and 3 are new
    $assert(
        $syncedCount === 2,
        'syncGuestWishlistToUser inserts newly saved guest items without duplicating existing item'
    );
    $savedAfterSync = getUserWishlistProductIds($conn, $syntheticUserId);
    $assert(
        count($savedAfterSync) === 3 &&
        in_array(1, $savedAfterSync, true) &&
        in_array(2, $savedAfterSync, true) &&
        in_array(3, $savedAfterSync, true),
        'user wishlist now accurately retains all 3 saved items'
    );

    // Test: Remove specific item
    $removeSuccess = removeFromWishlist($conn, $syntheticUserId, 2);
    $assert(
        $removeSuccess && !in_array(2, getUserWishlistProductIds($conn, $syntheticUserId), true),
        'removeFromWishlist removes target product ID'
    );

    // Test: Foreign key cascading delete (removing user automatically removes their wishlist rows)
    $deleteUserStmt = $conn->prepare('DELETE FROM users WHERE id = ?');
    $deleteUserStmt->bind_param('i', $syntheticUserId);
    $deleteUserStmt->execute();
    $deleteUserStmt->close();

    $remainingWishlistRows = (int) $conn->query("SELECT COUNT(*) FROM customer_wishlist WHERE user_id = {$syntheticUserId}")->fetch_row()[0];
    $assert(
        $remainingWishlistRows === 0,
        'database foreign key CASCADE removed all customer_wishlist records upon user deletion'
    );
} finally {
    if ($syntheticUserId > 0) {
        $conn->query("DELETE FROM users WHERE id = {$syntheticUserId}");
        $conn->query("DELETE FROM customer_wishlist WHERE user_id = {$syntheticUserId}");
    }
}

// Final sanity check: verify baseline counts
$finalWishlistCount = (int) $conn->query('SELECT COUNT(*) FROM customer_wishlist')->fetch_row()[0];
$finalUsersCount = (int) $conn->query('SELECT COUNT(*) FROM users')->fetch_row()[0];

$assert(
    $finalWishlistCount === $baselineWishlistCount && $finalUsersCount === $baselineUsersCount,
    'staging database fixture rows completely cleaned up with zero test data pollution'
);

echo 'ALL SMART SHOPPING STAGING TESTS PASSED SUCCESSFULLY.' . PHP_EOL;
