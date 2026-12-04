<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/catalog.php';

app_session_start();

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] < 1) {
    redirect(customerLoginUrl('my_orders.php'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Your session expired. Refresh the page and try again.');
}

$userId = (int) $_SESSION['user_id'];
$orderGroupId = filter_input(INPUT_POST, 'order_group_id', FILTER_VALIDATE_INT);
$orderLineId = filter_input(INPUT_POST, 'order_line_id', FILTER_VALIDATE_INT);

if (($orderGroupId === false || $orderGroupId === null || $orderGroupId < 1) &&
    ($orderLineId === false || $orderLineId === null || $orderLineId < 1)) {
    http_response_code(400);
    exit('A valid order reference is required.');
}

if ($orderGroupId !== false && $orderGroupId !== null && $orderGroupId > 0) {
    $statement = $conn->prepare(
        'SELECT product_table, product_id, quantity FROM orders WHERE user_id = ? AND order_id = ?'
    );
    $statement->bind_param('ii', $userId, $orderGroupId);
} else {
    $statement = $conn->prepare(
        'SELECT product_table, product_id, quantity FROM orders WHERE user_id = ? AND id = ?'
    );
    $statement->bind_param('ii', $userId, $orderLineId);
}

$statement->execute();
$lines = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

if (empty($lines)) {
    $_SESSION['msg'] = 'That order was not found in your account.';
    header('Location: my_orders.php');
    exit();
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
$_SESSION['cart'] = normalizeCatalogCart($conn, $_SESSION['cart']);

$addedCount = 0;
$skippedCount = 0;

foreach ($lines as $line) {
    $sourceTable = (string) ($line['product_table'] ?? 'products');
    $sourceId = (int) ($line['product_id'] ?? 0);
    $quantity = max(1, min(100, (int) ($line['quantity'] ?? 1)));

    if ($sourceId < 1) {
        $skippedCount++;
        continue;
    }

    $catalogItem = catalogProduct($conn, $sourceTable, $sourceId);
    if ($catalogItem === null) {
        $skippedCount++;
        continue;
    }

    $targetId = (int) ($catalogItem['shop_id'] ?? $catalogItem['id']);
    $existingIndex = null;
    foreach ($_SESSION['cart'] as $index => $cartItem) {
        $cTable = (string) ($cartItem['table'] ?? ($cartItem['product_table'] ?? ''));
        $cId = (int) ($cartItem['id'] ?? ($cartItem['product_id'] ?? 0));
        if ($cTable === $sourceTable && $cId === $targetId) {
            $existingIndex = $index;
            break;
        }
    }

    if ($existingIndex !== null) {
        $_SESSION['cart'][$existingIndex]['quantity'] = min(100, (int) $_SESSION['cart'][$existingIndex]['quantity'] + $quantity);
    } else {
        $_SESSION['cart'][] = [
            'id' => $targetId,
            'table' => $sourceTable,
            'product_id' => $targetId,
            'product_table' => $sourceTable,
            'name' => (string) ($catalogItem['shop_name'] ?? $catalogItem['name']),
            'price' => (float) $catalogItem['price'],
            'product_img' => (string) ($catalogItem['shop_image'] ?? $catalogItem['product_img']),
            'quantity' => $quantity,
            'catalog_available' => true,
        ];
    }
    $addedCount++;
}

$_SESSION['cart'] = normalizeCatalogCart($conn, $_SESSION['cart']);

if ($addedCount > 0) {
    if ($skippedCount > 0) {
        $_SESSION['cart_message'] = "Added available items to your cart. ({$skippedCount} unavailable items skipped)";
    } else {
        $_SESSION['cart_message'] = 'Items from your previous order were added to your cart.';
    }
    header('Location: cart.php');
    exit();
}

$_SESSION['msg'] = 'The products in this order are currently unavailable for reorder.';
header('Location: my_orders.php');
exit();
