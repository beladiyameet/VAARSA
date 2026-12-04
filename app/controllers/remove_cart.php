<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/catalog.php';
app_session_start();
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
    exit;
}

$_SESSION['cart'] = normalizeCatalogCart(
    $conn,
    isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : []
);

if (
    isset($_POST['product_id']) &&
    is_string($_POST['product_id'])
) {
    $productId = filter_var($_POST['product_id'], FILTER_VALIDATE_INT);

    if ($productId !== false && $productId >= 0 && isset($_SESSION['cart'][$productId])) {
        unset($_SESSION['cart'][$productId]);

        $totalAmount = 0;
        foreach ($_SESSION['cart'] as $product) {
            if ($product['catalog_available'] ?? false) {
                $totalAmount += (float) $product['price'] * (int) $product['quantity'];
            }
        }

        echo json_encode(["success" => true, "totalAmount" => $totalAmount, "cartCount" => array_sum(array_column($_SESSION['cart'], 'quantity'))]);
        exit;
    }
}

http_response_code(404);
echo json_encode(["success" => false, "message" => "Item not found in cart"]);
?>
