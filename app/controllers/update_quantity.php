<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/catalog.php';
require_once dirname(__DIR__) . '/coupons.php';
require_once dirname(__DIR__) . '/shipping.php';

app_session_start();
header("Content-Type: application/json; charset=UTF-8");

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

$_SESSION['cart'] = normalizeCatalogCart(
     $conn,
     isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : []
);

if (
     isset($_POST["index"], $_POST["quantity"]) &&
     is_string($_POST["index"]) &&
     is_string($_POST["quantity"])
) {
     $index = filter_var($_POST["index"], FILTER_VALIDATE_INT);
     $quantity = filter_var($_POST["quantity"], FILTER_VALIDATE_INT);

     if (
          $index !== false &&
          $index >= 0 &&
          $quantity !== false &&
          $quantity >= 1 &&
          $quantity <= 100 &&
          isset($_SESSION['cart'][$index]) &&
          ($_SESSION['cart'][$index]['catalog_available'] ?? false)
     ) {
          $_SESSION['cart'][$index]['quantity'] = $quantity;

          // Recompute cart financials
          $totalAmount = 0.0;
          $cartCount = 0;
          foreach ($_SESSION['cart'] as $it) {
               $qty = (int) ($it['quantity'] ?? 0);
               $cartCount += $qty;
               if (!empty($it['catalog_available'])) {
                    $totalAmount += (float) ($it['price'] ?? 0) * $qty;
               }
          }

          // Coupon validation
          $appliedCoupon = $_SESSION['applied_coupon'] ?? null;
          $discountAmount = 0.0;
          $couponCode = '';
          $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
          if (is_array($appliedCoupon) && isset($appliedCoupon['code']) && function_exists('validateCouponDiscount')) {
               $recheck = validateCouponDiscount($conn, (string) $appliedCoupon['code'], $totalAmount, ($userId !== false && $userId > 0) ? (int) $userId : null);
               if ($recheck['valid']) {
                    $discountAmount = (float) $recheck['discount_amount'];
                    $couponCode = (string) $appliedCoupon['code'];
                    $_SESSION['applied_coupon'] = $recheck;
               } else {
                    unset($_SESSION['applied_coupon']);
               }
          }

          // Shipping calculation
          $shippingInfo = function_exists('calculateShippingFee') ? calculateShippingFee($conn, $totalAmount) : ['fee' => 0.0, 'is_free' => true];
          $shippingFee = (float) ($shippingInfo['fee'] ?? 0.0);
          $payableAmount = max(0.0, $totalAmount - $discountAmount + $shippingFee);
          $unitPrice = (float) $_SESSION['cart'][$index]['price'];
          $lineTotal = $unitPrice * $quantity;

          echo json_encode([
               "success" => true,
               "line_total" => $lineTotal,
               "line_total_formatted" => number_format($lineTotal, 2),
               "subtotal" => $totalAmount,
               "subtotal_formatted" => number_format($totalAmount, 2),
               "discount" => $discountAmount,
               "discount_formatted" => number_format($discountAmount, 2),
               "coupon_code" => $couponCode,
               "shipping_fee" => $shippingFee,
               "shipping_formatted" => number_format($shippingFee, 2),
               "is_free_shipping" => !empty($shippingInfo['is_free']),
               "grand_total" => $payableAmount,
               "grand_total_formatted" => number_format($payableAmount, 2),
               "cart_count" => $cartCount
          ]);
          exit;
     }

     http_response_code(400);
     echo json_encode(["success" => false, "message" => "Select a valid cart item and quantity."]);
     exit;
}

http_response_code(400);
echo json_encode(["success" => false, "message" => "Failed to update quantity"]);