<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__) . '/returns.php';
require_once dirname(__DIR__) . '/rate_limiter.php';

app_session_start();

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId === null || $userId <= 0) {
    $_SESSION['msg'] = 'You must log in to submit a return request.';
    redirect(customerLoginUrl('returns.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $orderParam = isset($_GET['order_id']) && is_numeric($_GET['order_id']) ? '?order_id=' . (int) $_GET['order_id'] : '';
    redirect('returns.php' . $orderParam);
}

$returnTo = safeReturnPath($_POST['return_to'] ?? 'returns.php', 'returns.php');

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    $_SESSION['msg'] = 'Your session expired. Please try again.';
    $_SESSION['return_error'] = 'Your session expired. Please try again.';
    redirect($returnTo);
}

$rateIdentifier = 'user_' . $userId;
if (rateLimiterIsBlocked($conn, 'customer_return_request', $rateIdentifier)) {
    http_response_code(429);
    $_SESSION['msg'] = 'Too many requests. Please wait a few minutes before trying again.';
    $_SESSION['return_error'] = 'Too many requests. Please wait a few minutes before trying again.';
    redirect($returnTo);
}

$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
$requestType = trim((string) ($_POST['request_type'] ?? 'return_refund'));
$reason = trim((string) ($_POST['reason'] ?? ''));
$notes = trim((string) ($_POST['customer_notes'] ?? ''));

if ($orderId === false || $orderId <= 0) {
    $_SESSION['msg'] = 'Invalid order reference.';
    $_SESSION['return_error'] = 'Invalid order reference.';
    redirect($returnTo);
}

try {
    createReturnRequest($conn, (int) $userId, (int) $orderId, $requestType, $reason, $notes);
    rateLimiterReset($conn, 'customer_return_request', $rateIdentifier);
    $typeLabel = $requestType === 'replacement' ? 'Fresh replacement' : 'Return & refund';
    $successMsg = "Your $typeLabel request for Order #$orderId has been submitted successfully. Our support team will review your order within 24 hours.";
    $_SESSION['msg'] = $successMsg;
    $_SESSION['return_success'] = $successMsg;
} catch (Throwable $e) {
    rateLimiterHit($conn, 'customer_return_request', $rateIdentifier);
    $errMsg = 'Return request error: ' . $e->getMessage();
    $_SESSION['msg'] = $errMsg;
    $_SESSION['return_error'] = $errMsg;
}

redirect($returnTo);
