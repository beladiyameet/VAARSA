<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/helpers.php';
require_once __DIR__ . '/../../app/order_fulfillment.php';
require_once __DIR__ . '/../../app/order_payments.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
};

$validPaths = [
    'Home.php',
    'shopping.php',
    'profile.php?tab=orders',
];
foreach ($validPaths as $path) {
    $assert(safeReturnPath($path) === strtok($path, '?'), 'allowlisted local return path accepted: ' . $path);
}

$invalidPaths = [
    null,
    '',
    '//example.com',
    'https://example.com',
    'Home.php@evil.example',
    '../admin_panel/dashboard.php',
    'Home.php\\evil',
    'not-allowlisted.php',
    ['Home.php'],
];
foreach ($invalidPaths as $path) {
    $assert(safeReturnPath($path) === 'Home.php', 'unsafe or malformed return path rejected');
}

$_SESSION = [];
$token = sessionCsrfToken();
$assert(preg_match('/\A[a-f0-9]{64}\z/', $token) === 1, 'CSRF token is a 256-bit lowercase hexadecimal value');
$assert(isValidSessionCsrfToken($token), 'issued CSRF token validates');
$assert(!isValidSessionCsrfToken(str_repeat('0', 64)), 'unissued CSRF token is rejected');
$assert(!isValidSessionCsrfToken(['token']), 'non-string CSRF input is rejected');
$assert(!isValidSessionCsrfToken(str_repeat('a', 63)), 'malformed CSRF token is rejected');
$assert(!isValidSessionCsrfToken($token, 'missing_token'), 'token cannot validate against an absent session value');

$assert(orderFulfillmentNextStatuses('pending') === ['processing', 'cancelled'], 'pending fulfillment permits only processing or cancellation');
$assert(orderFulfillmentNextStatuses('processing') === ['shipped', 'cancelled'], 'processing fulfillment permits only shipping or cancellation');
$assert(orderFulfillmentNextStatuses('shipped') === ['delivered'], 'shipped fulfillment permits only delivery');
$assert(orderFulfillmentNextStatuses('delivered') === [], 'delivered fulfillment is terminal');
$assert(orderFulfillmentNextStatuses('cancelled') === [], 'cancelled fulfillment is terminal');

$deliveredCodGroup = [
    ['payment_status' => 'pending', 'payment_method' => 'cod', 'fulfillment_status' => 'delivered'],
    ['payment_status' => 'pending', 'payment_method' => 'cod', 'fulfillment_status' => 'delivered'],
];
$assert(orderPaymentGroupCanConfirmCodCollected($deliveredCodGroup), 'all-delivered pending COD group can be collected');
$assert(!orderPaymentGroupCanConfirmCodCollected([]), 'empty order group cannot be collected');
$assert(!orderPaymentGroupCanConfirmCodCollected([
    $deliveredCodGroup[0],
    ['payment_status' => 'completed', 'payment_method' => 'cod', 'fulfillment_status' => 'delivered'],
]), 'mixed payment group cannot be collected');
$assert(!orderPaymentGroupCanConfirmCodCollected([
    $deliveredCodGroup[0],
    ['payment_status' => 'pending', 'payment_method' => 'cod', 'fulfillment_status' => 'shipped'],
]), 'partially delivered COD group cannot be collected');
$assert(!orderPaymentGroupCanConfirmCodCollected([
    ['payment_status' => 'pending', 'payment_method' => 'online', 'fulfillment_status' => 'delivered'],
]), 'non-COD group cannot be recorded as COD collection');

echo "PASS: return-path and CSRF helper white-box tests.\n";
