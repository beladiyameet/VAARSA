<?php

declare(strict_types=1);

/**
 * Checks whether the customer_wishlist schema is available in the connected database.
 */
function wishlistSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available === null) {
        $result = $conn->query("SHOW TABLES LIKE 'customer_wishlist'");
        $available = $result instanceof mysqli_result && $result->num_rows === 1;
        if ($result instanceof mysqli_result) {
            $result->free();
        }
    }

    return $available;
}

/**
 * Returns an array of product IDs saved in the wishlist for the given user ID.
 *
 * @return int[]
 */
function getUserWishlistProductIds(mysqli $conn, int $userId): array
{
    if ($userId < 1 || !wishlistSchemaAvailable($conn)) {
        return [];
    }

    $statement = $conn->prepare(
        'SELECT product_id FROM customer_wishlist WHERE user_id = ? ORDER BY id DESC'
    );
    if (!$statement) {
        return [];
    }

    $statement->bind_param('i', $userId);
    $statement->execute();
    $result = $statement->get_result();
    $productIds = [];
    while ($row = $result->fetch_assoc()) {
        $productIds[] = (int) $row['product_id'];
    }
    $statement->close();

    return $productIds;
}

/**
 * Returns the number of wishlist items for a user.
 */
function getUserWishlistCount(mysqli $conn, int $userId): int
{
    if ($userId < 1 || !wishlistSchemaAvailable($conn)) {
        return 0;
    }

    $statement = $conn->prepare(
        'SELECT COUNT(*) FROM customer_wishlist WHERE user_id = ?'
    );
    if (!$statement) {
        return 0;
    }

    $statement->bind_param('i', $userId);
    $statement->execute();
    $count = (int) ($statement->get_result()->fetch_row()[0] ?? 0);
    $statement->close();

    return $count;
}

/**
 * Adds a product to a user's wishlist idempotently.
 */
function addToWishlist(mysqli $conn, int $userId, int $productId): bool
{
    if ($userId < 1 || $productId < 1 || !wishlistSchemaAvailable($conn)) {
        return false;
    }

    // Verify product exists and is active
    $checkStmt = $conn->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1');
    if (!$checkStmt) {
        return false;
    }
    $checkStmt->bind_param('i', $productId);
    $checkStmt->execute();
    $exists = $checkStmt->get_result()->num_rows === 1;
    $checkStmt->close();

    if (!$exists) {
        return false;
    }

    $userStmt = $conn->prepare('SELECT id FROM users WHERE id = ?');
    if (!$userStmt) {
        return false;
    }
    $userStmt->bind_param('i', $userId);
    $userStmt->execute();
    $userExists = $userStmt->get_result()->num_rows === 1;
    $userStmt->close();

    if (!$userExists) {
        return false;
    }

    $statement = $conn->prepare(
        'INSERT IGNORE INTO customer_wishlist (user_id, product_id) VALUES (?, ?)'
    );
    if (!$statement) {
        return false;
    }

    $statement->bind_param('ii', $userId, $productId);
    $success = $statement->execute();
    $statement->close();

    return $success;
}

/**
 * Removes a product from a user's wishlist.
 */
function removeFromWishlist(mysqli $conn, int $userId, int $productId): bool
{
    if ($userId < 1 || $productId < 1 || !wishlistSchemaAvailable($conn)) {
        return false;
    }

    $statement = $conn->prepare(
        'DELETE FROM customer_wishlist WHERE user_id = ? AND product_id = ?'
    );
    if (!$statement) {
        return false;
    }

    $statement->bind_param('ii', $userId, $productId);
    $success = $statement->execute();
    $statement->close();

    return $success;
}

/**
 * Toggles a product in the user's wishlist.
 *
 * @return array{is_saved: bool, count: int, success: bool}
 */
function toggleWishlistItem(mysqli $conn, int $userId, int $productId): array
{
    if ($userId < 1 || $productId < 1 || !wishlistSchemaAvailable($conn)) {
        return ['is_saved' => false, 'count' => 0, 'success' => false];
    }

    $checkStmt = $conn->prepare(
        'SELECT id FROM customer_wishlist WHERE user_id = ? AND product_id = ?'
    );
    if (!$checkStmt) {
        return ['is_saved' => false, 'count' => 0, 'success' => false];
    }

    $checkStmt->bind_param('ii', $userId, $productId);
    $checkStmt->execute();
    $isCurrentlySaved = $checkStmt->get_result()->num_rows > 0;
    $checkStmt->close();

    if ($isCurrentlySaved) {
        $removed = removeFromWishlist($conn, $userId, $productId);
        return [
            'is_saved' => false,
            'count' => getUserWishlistCount($conn, $userId),
            'success' => $removed,
        ];
    }

    $added = addToWishlist($conn, $userId, $productId);
    return [
        'is_saved' => true,
        'count' => getUserWishlistCount($conn, $userId),
        'success' => $added,
    ];
}

/**
 * Synchronizes an array of guest product IDs to the authenticated user's database wishlist.
 *
 * @param int[] $productIds
 * @return int Number of newly inserted items
 */
function syncGuestWishlistToUser(mysqli $conn, int $userId, array $productIds): int
{
    if ($userId < 1 || empty($productIds) || !wishlistSchemaAvailable($conn)) {
        return 0;
    }

    $existing = getUserWishlistProductIds($conn, $userId);
    $existingMap = array_flip($existing);

    $inserted = 0;
    foreach ($productIds as $rawId) {
        $productId = filter_var($rawId, FILTER_VALIDATE_INT);
        if ($productId === false || $productId === null || $productId < 1) {
            continue;
        }

        if (!isset($existingMap[$productId])) {
            if (addToWishlist($conn, $userId, (int) $productId)) {
                $existingMap[$productId] = true;
                $inserted++;
            }
        }
    }

    return $inserted;
}
