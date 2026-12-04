<?php
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/catalog.php';
app_session_start();

header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
     http_response_code(405);
     echo json_encode(["success" => false, "message" => "Method not allowed."]);
     exit;
}

if (!isValidSessionCsrfToken($_POST["csrf_token"] ?? null)) {
     http_response_code(403);
     echo json_encode(["success" => false, "message" => "Your session expired. Refresh the page and try again."]);
     exit;
}

if (
     isset($_POST["id"], $_POST["table"], $_POST["quantity"]) &&
     is_string($_POST["id"]) &&
     is_string($_POST["table"]) &&
     is_string($_POST["quantity"])
) {
     $productId = filter_var($_POST["id"], FILTER_VALIDATE_INT);
     $tableName = strtolower(trim($_POST["table"]));
     $quantity = filter_var($_POST["quantity"], FILTER_VALIDATE_INT);

     if ($productId === false || $productId < 1 || $quantity === false || $quantity < 1 || $quantity > 100) {
          http_response_code(400);
          echo json_encode(["success" => false, "message" => "Select a valid product and whole-number quantity."]);
          exit;
     }

     $product = catalogProduct($conn, $tableName, $productId);

     if ($product) {
          $cart = normalizeCatalogCart($conn, $_SESSION['cart'] ?? []);
          $product['table'] = 'products';
          $product['name'] = $product['display_name'];
          $product['product_img'] = $product['display_image'];
          $product['display_source'] = $product['display_source'];
          $product['display_source_id'] = $product['display_source_id'];
          $product['quantity'] = $quantity;
          $product['catalog_available'] = true;
          $_SESSION['cart'] = $cart;

          $found = false;
          foreach ($_SESSION['cart'] as &$cartItem) {
               if (
                    (int) ($cartItem['id'] ?? 0) === (int) $product['id'] &&
                    ($cartItem['table'] ?? '') === 'products' &&
                    ($cartItem['display_source'] ?? '') === $product['display_source'] &&
                    (int) ($cartItem['display_source_id'] ?? 0) === (int) $product['display_source_id']
               ) {
                    if ($cartItem['quantity'] + $quantity > 100) {
                         unset($cartItem);
                         http_response_code(400);
                         echo json_encode(["success" => false, "message" => "You can add up to 100 of this product."]);
                         exit;
                    }
                    $cartItem['quantity'] += $quantity;
                    $found = true;
                    break;
               }
          }
          if (!$found) {
               $_SESSION['cart'][] = $product;
          }
          unset($cartItem);

          echo json_encode(["success" => true, "cartCount" => array_sum(array_column($_SESSION['cart'], 'quantity'))]);
     } else {
          http_response_code(404);
          echo json_encode(["success" => false, "message" => "Product is no longer available."]);
     }
} else {
     http_response_code(400);
     echo json_encode(["success" => false, "message" => "Invalid cart request."]);
}