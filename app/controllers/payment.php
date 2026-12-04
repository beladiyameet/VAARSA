<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/catalog.php';
app_session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
     http_response_code(405);
     exit('Method not allowed.');
}

$csrfToken = $_POST['csrf_token'] ?? null;
if (!isValidSessionCsrfToken($csrfToken)) {
     http_response_code(403);
     exit('Your checkout session expired. Refresh the page and try again.');
}

$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
$productTable = $_POST['product_table'] ?? 'shopping';
$allowedTables = ['shopping', 'product', 'product_2', 'products'];

if (
     $productId === false ||
     $productId < 1 ||
     $quantity === false ||
     $quantity < 1 ||
     $quantity > 100 ||
     !is_string($productTable) ||
     !in_array($productTable, $allowedTables, true)
) {
     http_response_code(400);
     exit('Please choose a valid product and quantity.');
}

$product = catalogProduct($conn, $productTable, $productId);

if (!$product) {
     http_response_code(404);
     exit('This product is no longer available.');
}

if (!in_array($_POST['payment_method'] ?? '', ['cod', 'upi'], true)) {
     http_response_code(400);
     exit('The selected payment method is not supported.');
}

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
     $_SESSION['cart'] = normalizeCatalogCart(
          $conn,
          isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : []
     );

     $existingItem = null;
     foreach ($_SESSION['cart'] as $index => $cartItem) {
          if (
               (int) ($cartItem['id'] ?? 0) === $product['id'] &&
               ($cartItem['table'] ?? '') === 'products' &&
               ($cartItem['display_source'] ?? '') === $product['display_source'] &&
               (int) ($cartItem['display_source_id'] ?? 0) === $product['display_source_id']
          ) {
               $existingItem = $index;
               break;
          }
     }

     if ($existingItem !== null) {
          $newQuantity = (int) ($_SESSION['cart'][$existingItem]['quantity'] ?? 0) + $quantity;
          if ($newQuantity > 100) {
               http_response_code(400);
               exit('You can order up to 100 of this product.');
          }
          $_SESSION['cart'][$existingItem]['quantity'] = $newQuantity;
     } else {
          $product['table'] = 'products';
          $product['name'] = $product['display_name'];
          $product['product_img'] = $product['display_image'];
          $product['quantity'] = $quantity;
          $product['catalog_available'] = true;
          $_SESSION['cart'][] = $product;
     }

     redirect(customerLoginUrl('cod_form.php'));
}

$_SESSION['pending_cod_checkout'] = [
     'user_id' => $_SESSION['user_id'],
     'token' => bin2hex(random_bytes(32)),
     'items' => [[
          'id' => $product['id'],
          'table' => 'products',
          'display_source' => $product['display_source'],
          'display_source_id' => $product['display_source_id'],
          'quantity' => $quantity,
     ]],
];

redirect('cod_form.php');
