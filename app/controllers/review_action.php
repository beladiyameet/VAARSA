<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/reviews.php';

app_session_start();

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId === null || $userId < 1) {
    if (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Please sign in to submit a review.']);
        exit();
    }
    redirect(customerLoginUrl('customer_dashboard.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$returnUrl = safeReturnPath($_POST['return_to'] ?? 'customer_dashboard.php', 'customer_dashboard.php');

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    if (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Your session expired. Refresh the page and try again.']);
        exit();
    }
    $_SESSION['review_error'] = 'Your session expired. Refresh the page and try again.';
    redirect($returnUrl);
}

$userReviewIdentifier = 'user_' . $userId;
if (rateLimiterIsBlocked($conn, 'customer_review', $userReviewIdentifier)) {
    http_response_code(429);
    $msg = 'Too many reviews submitted recently. Please wait 15 minutes before submitting another review.';
    if (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $msg]);
        exit();
    }
    $_SESSION['review_error'] = $msg;
    redirect($returnUrl);
}

$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
$rating = filter_var($_POST['rating'] ?? 5, FILTER_VALIDATE_INT);
$headline = trim((string) ($_POST['headline'] ?? ''));
$reviewText = trim((string) ($_POST['review_text'] ?? ''));

if ($productId === false || $productId === null || $productId < 1) {
    rateLimiterHit($conn, 'customer_review', $userReviewIdentifier);
    $msg = 'Invalid product selected for review.';
    if (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $msg]);
        exit();
    }
    $_SESSION['review_error'] = $msg;
    redirect($returnUrl);
}

$result = submitProductReview($conn, (int) $userId, (int) $productId, (int) $rating, $headline, $reviewText);
rateLimiterHit($conn, 'customer_review', $userReviewIdentifier);

if (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
    header('Content-Type: application/json');
    if ($result['success']) {
        echo json_encode([
            'success' => true,
            'message' => 'Thank you! Your verified review has been published.',
            'review_id' => $result['review_id']
        ]);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Review could not be saved.']);
    }
    exit();
}

if ($result['success']) {
    $_SESSION['review_success'] = 'Thank you! Your verified review has been published.';
} else {
    $_SESSION['review_error'] = $result['error'] ?? 'Review could not be saved.';
}

$returnUrl = safeReturnPath($_POST['return_to'] ?? 'customer_dashboard.php', 'customer_dashboard.php');
redirect($returnUrl);
