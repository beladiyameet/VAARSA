<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/reviews.php';

header('Content-Type: application/json');

$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
if ($productId === false || $productId === null || $productId < 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid product requested.']);
    exit();
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$isLoggedIn = $userId !== false && $userId !== null && $userId > 0;

$summary = getProductReviewsSummary($conn, (int) $productId);
$reviews = getProductApprovedReviews($conn, (int) $productId, 25);

// Check if current user already submitted a review
$alreadyReviewed = false;
$canReview = false;

if ($isLoggedIn) {
    $stmt = $conn->prepare("SELECT id FROM product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $userId, $productId);
        $stmt->execute();
        $alreadyReviewed = $stmt->get_result()->num_rows > 0;
        $stmt->close();
    }
    $canReview = !$alreadyReviewed;
}

echo json_encode([
    'success' => true,
    'product_id' => $productId,
    'summary' => $summary,
    'reviews' => $reviews,
    'is_logged_in' => $isLoggedIn,
    'already_reviewed' => $alreadyReviewed,
    'can_review' => $canReview,
    'csrf_token' => sessionCsrfToken()
]);
