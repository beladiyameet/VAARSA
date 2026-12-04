<?php

declare(strict_types=1);

/**
 * Vaarsa Customer Product Reviews & Verified Ratings Module
 */

function reviewSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }
    $res = $conn->query("SHOW TABLES LIKE 'product_reviews'");
    $available = $res && $res->num_rows === 1;
    if ($res) {
        $res->free();
    }
    return $available;
}

/**
 * Verify if a customer is eligible to review a product (has completed/delivered order history).
 */
function canUserReviewProduct(mysqli $conn, int $userId, int $productId): bool
{
    if (!reviewSchemaAvailable($conn) || $userId <= 0 || $productId <= 0) {
        return false;
    }

    // Check if user already reviewed this product
    $stmtCheck = $conn->prepare("SELECT id FROM product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1");
    $stmtCheck->bind_param("ii", $userId, $productId);
    $stmtCheck->execute();
    $alreadyReviewed = $stmtCheck->get_result()->num_rows > 0;
    $stmtCheck->close();

    if ($alreadyReviewed) {
        return false;
    }

    // Check if user purchased this product
    $stmt = $conn->prepare("
        SELECT id FROM orders 
        WHERE user_id = ? 
          AND (unified_product_id = ? OR (product_table IN ('products', 'shopping') AND product_id = ?))
        LIMIT 1
    ");
    $stmt->bind_param("iii", $userId, $productId, $productId);
    $stmt->execute();
    $hasPurchased = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    return $hasPurchased;
}

/**
 * Submit a customer product review.
 */
function submitProductReview(mysqli $conn, int $userId, int $productId, int $rating, string $headline, string $reviewText): array
{
    if (!reviewSchemaAvailable($conn)) {
        return ['success' => false, 'error' => 'Review system is currently unavailable.'];
    }

    if ($userId <= 0 || $productId <= 0) {
        return ['success' => false, 'error' => 'Invalid user or product.'];
    }

    $rating = max(1, min(5, $rating));
    $headline = trim($headline);
    $reviewText = trim($reviewText);

    if (strlen($headline) < 3 || strlen($headline) > 150) {
        return ['success' => false, 'error' => 'Please provide a review headline between 3 and 150 characters.'];
    }

    if (strlen($reviewText) < 10 || strlen($reviewText) > 2000) {
        return ['success' => false, 'error' => 'Please provide review details between 10 and 2000 characters.'];
    }

    // Check duplicate
    $stmtDup = $conn->prepare("SELECT id FROM product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1");
    $stmtDup->bind_param("ii", $userId, $productId);
    $stmtDup->execute();
    if ($stmtDup->get_result()->num_rows > 0) {
        $stmtDup->close();
        return ['success' => false, 'error' => 'You have already submitted a review for this product.'];
    }
    $stmtDup->close();

    $stmt = $conn->prepare("
        INSERT INTO product_reviews (product_id, user_id, rating, headline, review_text, status, created_at)
        VALUES (?, ?, ?, ?, ?, 'approved', NOW())
    ");
    $stmt->bind_param("iiiss", $productId, $userId, $rating, $headline, $reviewText);
    $ok = $stmt->execute();
    $reviewId = $conn->insert_id;
    $stmt->close();

    if ($ok) {
        return ['success' => true, 'review_id' => $reviewId];
    }
    return ['success' => false, 'error' => 'Failed to save your review. Please try again.'];
}

/**
 * Get aggregate rating statistics for a product.
 */
function getProductReviewsSummary(mysqli $conn, int $productId): array
{
    $default = [
        'avg_rating' => 5.0,
        'total_reviews' => 0,
        'rating_counts' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]
    ];

    if (!reviewSchemaAvailable($conn) || $productId <= 0) {
        return $default;
    }

    $stmt = $conn->prepare("
        SELECT rating, COUNT(*) AS count 
        FROM product_reviews 
        WHERE product_id = ? AND status = 'approved'
        GROUP BY rating
    ");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $res = $stmt->get_result();

    $counts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $sum = 0;
    $total = 0;

    while ($r = $res->fetch_assoc()) {
        $star = (int) $r['rating'];
        $c = (int) $r['count'];
        if (isset($counts[$star])) {
            $counts[$star] = $c;
        }
        $sum += ($star * $c);
        $total += $c;
    }
    $stmt->close();

    $avg = $total > 0 ? round($sum / $total, 1) : 5.0;

    return [
        'avg_rating' => $avg,
        'total_reviews' => $total,
        'rating_counts' => $counts
    ];
}

/**
 * Retrieve approved customer reviews for a specific product.
 */
function getProductApprovedReviews(mysqli $conn, int $productId, int $limit = 10): array
{
    if (!reviewSchemaAvailable($conn) || $productId <= 0) {
        return [];
    }

    $stmt = $conn->prepare("
        SELECT r.id, r.rating, r.headline, r.review_text, r.created_at,
               COALESCE(u.username, 'Verified Customer') AS author_name
        FROM product_reviews r
        LEFT JOIN users u ON u.id = r.user_id
        WHERE r.product_id = ? AND r.status = 'approved'
        ORDER BY r.created_at DESC
        LIMIT ?
    ");
    $stmt->bind_param("ii", $productId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

/**
 * Retrieve reviews for admin moderation.
 */
function getAllReviewsForAdmin(mysqli $conn, string $status = 'all', int $limit = 50): array
{
    if (!reviewSchemaAvailable($conn)) {
        return [];
    }

    $sql = "
        SELECT r.id, r.product_id, r.user_id, r.rating, r.headline, r.review_text, r.status, r.created_at,
               COALESCE(p.name, 'Organic Product') AS product_name,
               COALESCE(u.username, 'Customer') AS author_name,
               u.email AS author_email
        FROM product_reviews r
        LEFT JOIN products p ON p.id = r.product_id
        LEFT JOIN users u ON u.id = r.user_id
    ";

    if ($status === 'approved' || $status === 'pending' || $status === 'rejected') {
        $sql .= " WHERE r.status = '$status' ";
    }
    $sql .= " ORDER BY r.created_at DESC LIMIT $limit";

    $res = $conn->query($sql);
    if (!$res) {
        return [];
    }
    $list = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
    return $list;
}

/**
 * Moderate review status (approve, reject).
 */
function moderateReviewStatus(mysqli $conn, int $reviewId, string $newStatus): bool
{
    if (!reviewSchemaAvailable($conn) || !in_array($newStatus, ['approved', 'pending', 'rejected'], true)) {
        return false;
    }
    $stmt = $conn->prepare("UPDATE product_reviews SET status = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("si", $newStatus, $reviewId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
