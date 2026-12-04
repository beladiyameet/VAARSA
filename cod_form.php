<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/catalog.php';
require_once __DIR__ . '/app/order_fulfillment.php';
require_once __DIR__ . '/app/store_notifications.php';
require_once __DIR__ . '/app/addresses.php';
require_once __DIR__ . '/app/inventory.php';
require_once __DIR__ . '/app/coupons.php';
require_once __DIR__ . '/app/shipping.php';
app_session_start();

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
     redirect(customerLoginUrl('cod_form.php'));
}

$user_id = $_SESSION['user_id'];
$fulfillmentAvailable = orderFulfillmentSchemaAvailable($conn);
$order_id = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

if ($order_id === false || ($order_id !== null && $order_id < 1)) {
     http_response_code(400);
     exit('Invalid order request.');
}

$pendingCheckout = $_SESSION['pending_cod_checkout'] ?? null;
$hasPendingCheckout = is_array($pendingCheckout)
     && (int) ($pendingCheckout['user_id'] ?? 0) === $user_id
     && isset($pendingCheckout['items'])
     && is_array($pendingCheckout['items']);
$hasCartItems = isset($_SESSION['cart']) && is_array($_SESSION['cart']) && count($_SESSION['cart']) > 0;

if ($order_id !== null) {
     $orderStatement = $conn->prepare('SELECT id, payment_method FROM orders WHERE id = ? AND user_id = ? AND customer_deleted_at IS NULL');
     $orderStatement->bind_param('ii', $order_id, $user_id);
     $orderStatement->execute();
     $existingOrder = $orderStatement->get_result()->fetch_assoc();
     $orderStatement->close();

     if ($existingOrder === null) {
          http_response_code(404);
          exit('Order not found.');
     }
     if ($existingOrder['payment_method'] !== 'cod') {
          http_response_code(409);
          exit('Cash on Delivery details cannot be added to an order using another payment method.');
     }

     $codStatement = $conn->prepare('SELECT id FROM cod WHERE order_id = ? AND user_id = ?');
     $codStatement->bind_param('ii', $order_id, $user_id);
     $codStatement->execute();
     $hasCodDetails = $codStatement->get_result()->num_rows > 0;
     $codStatement->close();

     if ($hasCodDetails) {
          redirect('order_confirmation.php?order_id=' . $order_id);
     }
} elseif (!$hasPendingCheckout && !$hasCartItems) {
     redirect('cart.php');
}

$csrfToken = sessionCsrfToken();
if (empty($_SESSION['order_submission_token']) || !is_string($_SESSION['order_submission_token'])) {
     $_SESSION['order_submission_token'] = bin2hex(random_bytes(16));
}
$orderSubmissionToken = $_SESSION['order_submission_token'];
$error = '';
$addressValue = '';
$phoneValue = '';
$formCheckoutType = '';
if ($order_id === null) {
     $postedCheckoutType = $_POST['checkout_type'] ?? null;
     if (is_string($postedCheckoutType) && in_array($postedCheckoutType, ['cart', 'buy_now'], true)) {
          $formCheckoutType = $postedCheckoutType;
     } else {
          $formCheckoutType = $hasPendingCheckout ? 'buy_now' : 'cart';
     }
}

$savedAddresses = addressSchemaAvailable($conn) ? getUserAddresses($conn, (int) $user_id) : [];
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && addressSchemaAvailable($conn)) {
     $defaultAddr = getDefaultUserAddress($conn, (int) $user_id);
     if ($defaultAddr !== null) {
          $addressParts = array_filter([
               $defaultAddr['recipient_name'],
               $defaultAddr['address_line1'],
               $defaultAddr['address_line2'],
               $defaultAddr['city'],
               $defaultAddr['state'] . ' - ' . $defaultAddr['postal_code']
          ]);
          $addressValue = implode(",\n", $addressParts);
          $phoneValue = $defaultAddr['phone'];
     }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
     $address = isset($_POST['address']) && is_string($_POST['address']) ? trim($_POST['address']) : '';
     $rawPhone = isset($_POST['phone']) && is_string($_POST['phone']) ? trim($_POST['phone']) : '';
     $phone = normalizePhoneNumber($rawPhone);
     $addressValue = $address;
     $phoneValue = $rawPhone;
     $submittedOrderToken = $_POST['order_submission_token'] ?? null;
     $sessionOrderToken = $_SESSION['order_submission_token'] ?? null;
     $selectedPaymentMethod = isset($_POST['payment_method']) && in_array($_POST['payment_method'], ['cod', 'upi'], true) ? $_POST['payment_method'] : 'cod';
     $upiUtr = isset($_POST['upi_utr']) && is_string($_POST['upi_utr']) ? trim($_POST['upi_utr']) : '';

     $orderRateIdentifier = 'user_' . $user_id;
     if (rateLimiterIsBlocked($conn, 'customer_order', $orderRateIdentifier)) {
          http_response_code(429);
          $error = 'Too many checkout attempts. Please wait 15 minutes before placing another order.';
     } elseif (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
          $error = 'Your session expired. Refresh the page and try again.';
     } elseif (
          !is_string($submittedOrderToken) ||
          !is_string($sessionOrderToken) ||
          !hash_equals($sessionOrderToken, $submittedOrderToken)
     ) {
          $error = 'This checkout request has already been submitted or expired. Please check your order history.';
     } elseif ($address === '' || strlen($address) < 5 || strlen($address) > 2000 || !preg_match('/^[0-9]{7,15}$/', $phone) || !isValidPhoneNumber($phone)) {
          rateLimiterHit($conn, 'customer_order', $orderRateIdentifier);
          $error = 'Enter a valid delivery address (at least 5 characters) and a phone number containing 7 to 15 digits.';
     } elseif (
          $order_id === null &&
          $formCheckoutType === 'buy_now' &&
          (
               !$hasPendingCheckout ||
               !isset($pendingCheckout['token']) ||
               !is_string($pendingCheckout['token']) ||
               !isset($_POST['checkout_token']) ||
               !is_string($_POST['checkout_token']) ||
               !hash_equals($pendingCheckout['token'], $_POST['checkout_token'])
          )
     ) {
          rateLimiterHit($conn, 'customer_order', $orderRateIdentifier);
          $error = 'This Buy Now checkout has expired. Please start again from the product page.';
     } else {
          // Consume submission token immediately to prevent duplicate orders
          unset($_SESSION['order_submission_token']);
          $transactionStarted = false;
          try {
               $conn->begin_transaction();
               $transactionStarted = true;

               if ($order_id !== null) {
                    $lockOrder = $conn->prepare('SELECT id, payment_method FROM orders WHERE id = ? AND user_id = ? AND customer_deleted_at IS NULL FOR UPDATE');
                    $lockOrder->bind_param('ii', $order_id, $user_id);
                    $lockOrder->execute();
                    $existingOrder = $lockOrder->get_result()->fetch_assoc();
                    $lockOrder->close();

                    if ($existingOrder === null) {
                         $conn->rollback();
                         http_response_code(404);
                         exit('Order not found.');
                    }
                    if (!in_array($existingOrder['payment_method'], ['cod', 'upi'], true)) {
                         $conn->rollback();
                         http_response_code(409);
                         exit('Delivery details cannot be added to an order using another payment method.');
                    }

                    $checkCod = $conn->prepare('SELECT id FROM cod WHERE order_id = ? AND user_id = ?');
                    $checkCod->bind_param('ii', $order_id, $user_id);
                    $checkCod->execute();
                    $hasCodDetails = $checkCod->get_result()->num_rows > 0;
                    $checkCod->close();
                    if (!$hasCodDetails) {
                         $insertCod = $conn->prepare('INSERT INTO cod (user_id, order_id, address, phone) VALUES (?, ?, ?, ?)');
                         $insertCod->bind_param('iiss', $user_id, $order_id, $address, $phone);
                         $insertCod->execute();
                         $insertCod->close();
                    }

                    $conn->commit();
                    redirect('order_confirmation.php?order_id=' . $order_id);
               }

               $checkoutType = $formCheckoutType;
               if ($checkoutType === 'cart') {
                    $items = $_SESSION['cart'] ?? [];
                    if (!is_array($items) || $items === []) {
                         throw new RuntimeException('The cart is empty.');
                    }
               } elseif ($checkoutType === 'buy_now' && $hasPendingCheckout) {
                    $items = $pendingCheckout['items'];
               } elseif ($checkoutType === '' && $hasPendingCheckout) {
                    $items = $pendingCheckout['items'];
               } else {
                    throw new RuntimeException('The checkout is no longer available.');
               }

               $checkoutOrderId = null;
               foreach ($items as $item) {
                    $productId = filter_var(is_array($item) ? ($item['id'] ?? null) : null, FILTER_VALIDATE_INT);
                    $quantity = filter_var(is_array($item) ? ($item['quantity'] ?? null) : null, FILTER_VALIDATE_INT);
                    if (
                         !is_array($item) ||
                         $productId === false ||
                         $productId < 1 ||
                         $quantity === false ||
                         $quantity < 1 ||
                         $quantity > 100
                    ) {
                         throw new RuntimeException('Invalid item in checkout.');
                    }

                    $product = catalogCartItem($conn, $item, true);
                    if (!$product) {
                         throw new RuntimeException('A product in your checkout is not mapped or is no longer available.');
                    }
                    $price = (float) $product['price'];
                    $snapshotName = (string) $product['display_name'];
                    $snapshotImage = (string) $product['display_image'];

                    $groupId = $checkoutOrderId ?? 0;
                    $orderPaymentStatus = ($selectedPaymentMethod === 'upi' && $upiUtr !== '') ? 'completed' : 'pending';
                    $adminNotes = ($selectedPaymentMethod === 'upi')
                         ? ($upiUtr !== '' ? ('UPI Ref: ' . substr($upiUtr, 0, 80)) : 'UPI QR Payment')
                         : null;

                    $insertOrderSql = $fulfillmentAvailable
                         ? "INSERT INTO orders
                            (order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method, payment_status, fulfillment_status, order_date, admin_notes, quantity, product_name_snapshot, product_image_snapshot)
                            VALUES (?, ?, ?, 'products', ?, ?, ?, ?, 'pending', NOW(), ?, ?, ?, ?)"
                         : "INSERT INTO orders
                            (order_id, user_id, product_id, product_table, unified_product_id, total_price, payment_method, payment_status, order_date, admin_notes, quantity, product_name_snapshot, product_image_snapshot)
                            VALUES (?, ?, ?, 'products', ?, ?, ?, ?, NOW(), ?, ?, ?, ?)";
                    $insertOrder = $conn->prepare($insertOrderSql);
                    $unifiedProductId = (int) $product['id'];
                    if (inventorySchemaAvailable($conn)) {
                         $reserved = inventoryReserveStock($conn, $unifiedProductId, $quantity, (string) $groupId, "user#{$user_id}");
                         if (!$reserved) {
                              throw new RuntimeException("Sorry, '{$snapshotName}' only has limited stock available or is sold out.");
                         }
                    }
                    $insertOrder->bind_param(
                         'iiiidsssiss',
                         $groupId,
                         $user_id,
                         $unifiedProductId,
                         $unifiedProductId,
                         $price,
                         $selectedPaymentMethod,
                         $orderPaymentStatus,
                         $adminNotes,
                         $quantity,
                         $snapshotName,
                         $snapshotImage
                    );
                    $insertOrder->execute();
                    $createdOrderId = $insertOrder->insert_id;
                    $insertOrder->close();
                    $unitCost = $product['unit_cost'] ?? null;
                    if ($unitCost !== null && !is_string($unitCost)) {
                         throw new RuntimeException('The catalog returned an invalid unit cost.');
                    }
                    catalogRecordOrderCostSnapshot(
                         $conn,
                         $createdOrderId,
                         $unitCost
                    );

                    if ($checkoutOrderId === null) {
                         $checkoutOrderId = $createdOrderId;
                         // Use the existing order_id field to associate this checkout's line items.
                         $setGroupId = $conn->prepare('UPDATE orders SET order_id = ? WHERE id = ? AND user_id = ?');
                         $setGroupId->bind_param('iii', $checkoutOrderId, $createdOrderId, $user_id);
                         $setGroupId->execute();
                         $setGroupId->close();
                    }

                    $insertCod = $conn->prepare('INSERT INTO cod (user_id, order_id, address, phone) VALUES (?, ?, ?, ?)');
                    $insertCod->bind_param('iiss', $user_id, $createdOrderId, $address, $phone);
                    $insertCod->execute();
                    $insertCod->close();
               }

               if ($checkoutOrderId === null) {
                    throw new RuntimeException('The checkout contains no products.');
               }

               // Record coupon redemption if coupon was applied
               $appliedCoupon = $_SESSION['applied_coupon'] ?? null;
               if (is_array($appliedCoupon) && isset($appliedCoupon['coupon_id']) && couponSchemaAvailable($conn)) {
                    $cSubtotal = 0.0;
                    foreach ($items as $ci) {
                         $cProd = catalogCartItem($conn, $ci, true);
                         if ($cProd) {
                              $cSubtotal += (float) $cProd['price'] * (int) ($ci['quantity'] ?? 1);
                         }
                    }
                    $cVal = validateCouponDiscount($conn, (string) $appliedCoupon['code'], $cSubtotal, $user_id);
                    if ($cVal['valid']) {
                         applyCouponToOrder(
                              $conn,
                              (int) $appliedCoupon['coupon_id'],
                              $user_id,
                              (string) $checkoutOrderId,
                              (float) $cVal['discount_amount'],
                              $cSubtotal
                         );
                    }
                    unset($_SESSION['applied_coupon']);
               }

               storeNotificationOrderPlaced($conn, $user_id, $checkoutOrderId);
               $orderConfirmationEmailKey = storeNotificationQueueOrderEmailSafely(
                    $conn,
                    $user_id,
                    $checkoutOrderId,
                    'order_confirmed'
               );
               $conn->commit();
               $transactionStarted = false;
               if ($orderConfirmationEmailKey !== null) {
                    storeNotificationDeliverOrderEmail($conn, $orderConfirmationEmailKey);
               }
               if ($checkoutType === 'cart') {
                    unset($_SESSION['cart']);
               }
               unset($_SESSION['pending_cod_checkout']);
               rateLimiterHit($conn, 'customer_order', $orderRateIdentifier);
               redirect('order_confirmation.php?order_id=' . $checkoutOrderId);
          } catch (mysqli_sql_exception | RuntimeException $checkoutError) {
               if ($transactionStarted) {
                    $conn->rollback();
               }
               // Re-issue a fresh submission token so customer can correct any errors and retry
               $_SESSION['order_submission_token'] = bin2hex(random_bytes(16));
               $orderSubmissionToken = $_SESSION['order_submission_token'];
               error_log('COD checkout failed: ' . $checkoutError->getMessage());
               if ($checkoutError instanceof RuntimeException && str_contains($checkoutError->getMessage(), 'stock')) {
                    $error = $checkoutError->getMessage();
               } else {
                    $error = 'We could not place your order. Please review your details and try again.';
               }
          }
     }
}

// Calculate display items and total for the order summary sidebar
$displayItems = [];
$displayTotal = 0.0;

if ($order_id !== null) {
     $itemStmt = $conn->prepare('SELECT product_name_snapshot, product_image_snapshot, total_price, quantity FROM orders WHERE (id = ? OR order_id = ?) AND user_id = ? AND customer_deleted_at IS NULL');
     $itemStmt->bind_param('iii', $order_id, $order_id, $user_id);
     $itemStmt->execute();
     $itemResult = $itemStmt->get_result();
     while ($it = $itemResult->fetch_assoc()) {
          $qty = (int) $it['quantity'];
          $unitPrice = (float) $it['total_price'];
          $lineTotal = $unitPrice * $qty;
          $displayTotal += $lineTotal;
          $displayItems[] = [
               'name' => (string) $it['product_name_snapshot'],
               'image' => catalogDisplayImagePath((string) $it['product_image_snapshot']),
               'price' => $unitPrice,
               'quantity' => $qty,
               'total' => $lineTotal,
          ];
     }
     $itemStmt->close();
} else {
     $rawItems = ($formCheckoutType === 'buy_now' && $hasPendingCheckout)
          ? ($pendingCheckout['items'] ?? [])
          : ($_SESSION['cart'] ?? []);

     foreach ($rawItems as $rawItem) {
          if (!is_array($rawItem)) {
               continue;
          }
          $resolvedProduct = catalogCartItem($conn, $rawItem);
          if ($resolvedProduct !== null) {
               $qty = filter_var($rawItem['quantity'] ?? 1, FILTER_VALIDATE_INT);
               $qty = ($qty === false || $qty < 1 || $qty > 100) ? 1 : $qty;
               $unitPrice = (float) $resolvedProduct['price'];
               $lineTotal = $unitPrice * $qty;
               $displayTotal += $lineTotal;
               $displayItems[] = [
                    'name' => (string) $resolvedProduct['display_name'],
                    'image' => catalogDisplayImagePath((string) $resolvedProduct['display_image']),
                    'price' => $unitPrice,
                    'quantity' => $qty,
                    'total' => $lineTotal,
               ];
          }
     }
}

// Check for applied promo coupon
$appliedCoupon = $_SESSION['applied_coupon'] ?? null;
$displayDiscount = 0.0;
if (is_array($appliedCoupon) && isset($appliedCoupon['code']) && couponSchemaAvailable($conn)) {
     $cCheck = validateCouponDiscount($conn, (string) $appliedCoupon['code'], $displayTotal, $user_id);
     if ($cCheck['valid']) {
          $displayDiscount = (float) $cCheck['discount_amount'];
     } else {
          unset($_SESSION['applied_coupon']);
          $appliedCoupon = null;
     }
}
$shippingInfo = calculateShippingFee($conn, $displayTotal);
$shippingFee = $shippingInfo['fee'];
$grandPayable = max(0.0, $displayTotal - $displayDiscount + $shippingFee);
?>

<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <title>Delivery & Payment Details | Vaarsa</title>
     <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="stylesheet" href="css/comman.css?v=20261021.6">
     <link rel="stylesheet" href="css/app.css?v=20261016.4">
     <link rel="stylesheet" href="css/cod_form.css?v=20261025.2">
     <link rel="stylesheet" href="css/all.min.css">
     <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>

<body class="cod-details-page">
     <?php
     $storeHeaderActive = 'cart';
     require __DIR__ . '/app/views/store_header.php';
     ?>

     <main class="checkout-wrapper">
          <header class="checkout-header">
               <span class="checkout-header__eyebrow"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Secure Checkout</span>
               <h1>Delivery & Payment Details</h1>
               <p>Provide your delivery address below to complete your Cash on Delivery order.</p>
          </header>

          <?php if (!empty($error)): ?>
               <div class="form-message--error" role="alert">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
               </div>
          <?php endif; ?>

          <div class="checkout-layout">
               <!-- Left Column: Delivery & Payment Details Form -->
               <section class="checkout-main">
                    <form method="POST" class="checkout-form" id="checkout-cod-form">
                         <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sessionCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
                          <input type="hidden" name="order_submission_token" value="<?php echo htmlspecialchars($orderSubmissionToken, ENT_QUOTES, 'UTF-8'); ?>">
                         <?php if ($order_id === null): ?>
                              <input type="hidden" name="checkout_type" value="<?php echo htmlspecialchars($formCheckoutType, ENT_QUOTES, 'UTF-8'); ?>">
                              <?php if ($formCheckoutType === 'buy_now' && $hasPendingCheckout && isset($pendingCheckout['token']) && is_string($pendingCheckout['token'])): ?>
                                   <input type="hidden" name="checkout_token" value="<?php echo htmlspecialchars($pendingCheckout['token'], ENT_QUOTES, 'UTF-8'); ?>">
                              <?php endif; ?>
                         <?php endif; ?>

                         <div class="checkout-card">
                              <h2 class="checkout-card__title"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Delivery Address</h2>
                              <?php if (!empty($savedAddresses)): ?>
                                   <div class="checkout-saved-addresses-wrap">
                                        <div class="checkout-saved-addresses-header">
                                             <label class="checkout-saved-addresses-title"><i class="fa-solid fa-address-book" aria-hidden="true"></i> Saved Delivery Addresses</label>
                                             <span class="checkout-saved-addresses-sub">1-Click autofill</span>
                                        </div>
                                        <div class="checkout-saved-addresses-grid">
                                             <?php foreach ($savedAddresses as $sIdx => $sAddr):
                                                  $sParts = array_filter([
                                                       $sAddr['recipient_name'],
                                                       $sAddr['address_line1'],
                                                       $sAddr['address_line2'],
                                                       $sAddr['city'],
                                                       $sAddr['state'] . ' - ' . $sAddr['postal_code']
                                                  ]);
                                                  $formattedAddr = implode(",\n", $sParts);
                                                  $isDefault = ((int) ($sAddr['is_default'] ?? 0) === 1);
                                             ?>
                                                  <button type="button" class="saved-addr-chip <?php echo ($isDefault && empty($_POST)) ? 'is-selected' : ''; ?>"
                                                          data-address="<?php echo htmlspecialchars($formattedAddr, ENT_QUOTES, 'UTF-8'); ?>"
                                                          data-phone="<?php echo htmlspecialchars($sAddr['phone'], ENT_QUOTES, 'UTF-8'); ?>">
                                                       <div class="saved-addr-chip__head">
                                                            <strong><?php echo htmlspecialchars($sAddr['recipient_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                            <?php if ($isDefault): ?>
                                                                 <span class="saved-addr-badge"><i class="fa-solid fa-star"></i> Default</span>
                                                            <?php endif; ?>
                                                       </div>
                                                       <p class="saved-addr-chip__text"><?php echo htmlspecialchars($sAddr['address_line1'] . (!empty($sAddr['address_line2']) ? ', ' . $sAddr['address_line2'] : '') . ', ' . $sAddr['city'] . ' ' . $sAddr['postal_code'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                       <span class="saved-addr-chip__phone"><i class="fa-solid fa-phone"></i> <?php echo htmlspecialchars($sAddr['phone'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                  </button>
                                             <?php endforeach; ?>
                                        </div>
                                   </div>
                              <?php endif; ?>
                              <div class="form-group">
                                   <label for="delivery-address">Street Address, Flat / House No., Area & PIN Code</label>
                                   <textarea id="delivery-address" name="address" maxlength="2000" autocomplete="street-address" placeholder="e.g. Flat 402, Green Park Apartments, MG Road, Pune, Maharashtra 411001" required><?php echo htmlspecialchars($addressValue, ENT_QUOTES, 'UTF-8'); ?></textarea>
                                   <p class="form-hint">Please include landmark, city, state, and postal code for prompt delivery.</p>
                              </div>
                         </div>

                         <div class="checkout-card">
                              <h2 class="checkout-card__title"><i class="fa-solid fa-phone" aria-hidden="true"></i> Contact Phone Number</h2>
                              <div class="form-group">
                                   <label for="delivery-phone">Mobile Number <small>(for delivery updates)</small></label>
                                   <input id="delivery-phone" type="tel" name="phone" inputmode="numeric" value="<?php echo htmlspecialchars($phoneValue, ENT_QUOTES, 'UTF-8'); ?>" pattern="[0-9]{7,15}" minlength="7" maxlength="15" autocomplete="tel" placeholder="e.g. 9876543210" required>
                                   <div id="phone-feedback" style="display:flex; justify-content:space-between; align-items:center; font-size:12px; margin-top:4px;">
                                        <span class="form-hint" id="phone-hint">Our courier partner will call or send SMS updates to this number.</span>
                                        <span id="phone-counter" style="color:var(--app-muted,#777); font-weight:600;"></span>
                                   </div>
                              </div>
                         </div>

                         <div class="checkout-card">
                              <h2 class="checkout-card__title"><i class="fa-solid fa-credit-card" aria-hidden="true"></i> Select Payment Method</h2>

                              <div class="payment-options-grid">
                                   <label class="payment-option-card payment-option-card--active" id="card-pm-cod" for="pm-cod">
                                        <input type="radio" name="payment_method" id="pm-cod" value="cod" checked class="payment-option-radio">
                                        <div class="payment-option-card__content">
                                             <div class="payment-option-card__header">
                                                  <span class="payment-option-icon"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i></span>
                                                  <div>
                                                       <strong class="payment-option-title">Cash on Delivery (COD)</strong>
                                                       <p class="payment-option-desc">Pay upon delivery via cash or UPI directly to delivery agent.</p>
                                                  </div>
                                             </div>
                                             <span class="payment-option-badge"><i class="fa-solid fa-check" aria-hidden="true"></i> Pay at Doorstep</span>
                                        </div>
                                   </label>

                                   <label class="payment-option-card" id="card-pm-upi" for="pm-upi">
                                        <input type="radio" name="payment_method" id="pm-upi" value="upi" class="payment-option-radio">
                                        <div class="payment-option-card__content">
                                             <div class="payment-option-card__header">
                                                  <span class="payment-option-icon payment-option-icon--upi"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span>
                                                  <div>
                                                       <strong class="payment-option-title">Instant UPI QR Code</strong>
                                                       <p class="payment-option-desc">Pay instantly using GPay, PhonePe, Paytm, BHIM — zero fees.</p>
                                                  </div>
                                             </div>
                                             <span class="payment-option-badge payment-option-badge--upi"><i class="fa-solid fa-bolt" aria-hidden="true"></i> Instant • 0% Fee</span>
                                        </div>
                                   </label>
                              </div>

                              <!-- UPI QR Panel (Revealed when UPI is chosen) -->
                              <div id="upi-payment-panel" class="upi-payment-panel" style="display: none;">
                                   <div class="upi-qr-card">
                                        <div class="upi-qr-header">
                                             <h3 class="upi-qr-title"><i class="fa-solid fa-mobile-screen-button"></i> Scan QR to Pay ₹<?php echo number_format($grandPayable, 2); ?></h3>
                                             <p class="upi-qr-subtitle">Scan using any UPI app on your mobile phone</p>
                                        </div>

                                        <div class="upi-qr-display">
                                             <?php
                                             $merchantUpiId = 'vaarsa.organic@upi';
                                             $merchantName = 'Vaarsa Organic Living';
                                             $upiAmountFormatted = number_format($grandPayable, 2, '.', '');
                                             $upiNote = 'Vaarsa Order';
                                             $upiPaymentUri = 'upi://pay?pa=' . urlencode($merchantUpiId) . '&pn=' . urlencode($merchantName) . '&am=' . $upiAmountFormatted . '&cu=INR&tn=' . urlencode($upiNote);
                                             $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode($upiPaymentUri);
                                             ?>
                                             <div class="upi-qr-frame">
                                                  <img id="upi-qr-image"
                                                       src="<?php echo htmlspecialchars($qrCodeUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                       onerror="if(this.dataset.fallback!=='1'){this.dataset.fallback='1';this.src='https://quickchart.io/qr?text=<?php echo rawurlencode($upiPaymentUri); ?>&size=200';}"
                                                       alt="Scan UPI QR Code to pay ₹<?php echo number_format($grandPayable, 2); ?>"
                                                       class="upi-qr-img"
                                                       width="180"
                                                       height="180">
                                                  <a href="<?php echo htmlspecialchars($upiPaymentUri, ENT_QUOTES, 'UTF-8'); ?>" class="btn-open-upi-app" id="btn-open-upi-app">
                                                       <i class="fa-solid fa-mobile-screen-button"></i> Open in UPI App
                                                  </a>
                                             </div>

                                             <div class="upi-details-col">
                                                  <div class="upi-vpa-pill">
                                                       <span class="upi-vpa-label">Merchant UPI ID:</span>
                                                       <code class="upi-vpa-code" id="upi-vpa-text"><?php echo htmlspecialchars($merchantUpiId, ENT_QUOTES, 'UTF-8'); ?></code>
                                                       <button type="button" class="btn-copy-vpa" id="btn-copy-vpa" title="Copy UPI ID to clipboard">
                                                            <i class="fa-regular fa-copy" aria-hidden="true"></i> <span id="copy-vpa-label">Copy</span>
                                                       </button>
                                                  </div>

                                                  <div class="upi-app-badges">
                                                       <span class="upi-app-tag"><i class="fa-brands fa-google-pay"></i> GPay</span>
                                                       <span class="upi-app-tag"><i class="fa-solid fa-wallet"></i> PhonePe</span>
                                                       <span class="upi-app-tag"><i class="fa-solid fa-indian-rupee-sign"></i> Paytm</span>
                                                       <span class="upi-app-tag"><i class="fa-solid fa-shield"></i> BHIM</span>
                                                       <span class="upi-app-tag"><i class="fa-regular fa-credit-card"></i> Any UPI</span>
                                                  </div>

                                                  <div class="upi-utr-group">
                                                       <label for="upi_utr_input" class="upi-utr-label">
                                                            <span>Transaction / UTR Number</span>
                                                            <small class="upi-utr-optional">(Optional — speeds up order verification)</small>
                                                       </label>
                                                       <input type="text"
                                                              name="upi_utr"
                                                              id="upi_utr_input"
                                                              class="upi-utr-input"
                                                              maxlength="50"
                                                              placeholder="e.g. 12-digit UTR ref from payment app"
                                                              autocomplete="off">
                                                  </div>
                                             </div>
                                        </div>

                                        <div class="upi-instructions">
                                             <ol>
                                                  <li>Open <strong>GPay, PhonePe, Paytm</strong> or any UPI app.</li>
                                                  <li>Scan the QR code above or pay to <code><?php echo htmlspecialchars($merchantUpiId, ENT_QUOTES, 'UTF-8'); ?></code>.</li>
                                                  <li>Enter amount ₹<?php echo number_format($grandPayable, 2); ?> and complete payment.</li>
                                                  <li>Click the button below to confirm your order.</li>
                                             </ol>
                                        </div>
                                   </div>
                              </div>

                              <button type="submit" class="checkout-submit-btn" id="btn-place-order">
                                   <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                   <span id="btn-place-order-text">Confirm & Place Cash on Delivery Order • ₹<?php echo number_format($grandPayable, 2); ?></span>
                              </button>

                              <div class="checkout-trust-footer">
                                   <span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> 100% Secure Checkout</span>
                                   <span><i class="fa-solid fa-truck" aria-hidden="true"></i> Fast Dispatch</span>
                                   <span><i class="fa-solid fa-leaf" aria-hidden="true"></i> Certified Organic</span>
                              </div>
                         </div>
                    </form>
               </section>

               <!-- Right Column: Sticky Order Summary Sidebar -->
               <aside class="checkout-sidebar">
                    <div class="checkout-card checkout-summary">
                         <h2 class="checkout-card__title">
                              <i class="fa-solid fa-basket-shopping" aria-hidden="true"></i>
                              <span>Order Summary</span>
                         </h2>

                         <?php if ($displayItems !== []): ?>
                              <div class="summary-items-list">
                                   <?php foreach ($displayItems as $item): ?>
                                        <div class="summary-item">
                                             <img src="<?php echo htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>" class="summary-item__image">
                                             <div class="summary-item__details">
                                                  <h4 class="summary-item__name"><?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                                  <p class="summary-item__qty">Qty: <?php echo (int) $item['quantity']; ?> × ₹<?php echo number_format((float) $item['price'], 2); ?></p>
                                             </div>
                                             <span class="summary-item__price">₹<?php echo number_format((float) $item['total'], 2); ?></span>
                                        </div>
                                   <?php endforeach; ?>
                              </div>
                         <?php else: ?>
                              <p class="summary-item__qty">No items loaded for this checkout.</p>
                         <?php endif; ?>

                         <div class="summary-totals">
                              <div class="summary-totals__row">
                                   <span>Items Subtotal</span>
                                   <span>₹<?php echo number_format($displayTotal, 2); ?></span>
                              </div>
                              <?php if ($displayDiscount > 0 && is_array($appliedCoupon)): ?>
                                   <div class="summary-totals__row" style="color:#15803d; font-weight:600;">
                                        <span>Promo (<?php echo htmlspecialchars((string) $appliedCoupon['code'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                        <span>- ₹<?php echo number_format($displayDiscount, 2); ?></span>
                                   </div>
                              <?php endif; ?>
                              <div class="summary-totals__row">
                                   <span>Delivery Fee</span>
                                   <?php if ($shippingInfo['is_free']): ?>
                                        <span class="badge-free-shipping">FREE</span>
                                   <?php else: ?>
                                        <span style="font-weight:700; color:#354a2b;">₹<?php echo number_format($shippingFee, 2); ?></span>
                                   <?php endif; ?>
                              </div>
                              <div class="summary-totals__row summary-totals__row--grand">
                                   <span>Grand Total</span>
                                   <span>₹<?php echo number_format($grandPayable, 2); ?></span>
                              </div>
                         </div>

                         <div class="summary-perks">
                              <div><i class="fa-solid fa-seedling" aria-hidden="true"></i> 100% Certified Organic & Pure</div>
                              <div><i class="fa-solid fa-box" aria-hidden="true"></i> Carefully Packed in Food-Safe Jars</div>
                              <div><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Easy Returns Policy</div>
                         </div>
                    </div>
               </aside>
          </div>
     </main>
     <script>
     document.addEventListener('DOMContentLoaded', function () {
          const phoneInput = document.getElementById('delivery-phone');
          const phoneCounter = document.getElementById('phone-counter');
          const phoneHint = document.getElementById('phone-hint');
          const form = document.getElementById('checkout-cod-form');
          const submitBtn = document.getElementById('btn-place-order');

          // Payment Method Switcher (COD vs Instant UPI QR)
          const codRadio = document.getElementById('pm-cod');
          const upiRadio = document.getElementById('pm-upi');
          const upiPanel = document.getElementById('upi-payment-panel');
          const cardCod = document.getElementById('card-pm-cod');
          const cardUpi = document.getElementById('card-pm-upi');
          const orderBtnText = document.getElementById('btn-place-order-text');
          const copyVpaBtn = document.getElementById('btn-copy-vpa');
          const copyVpaLabel = document.getElementById('copy-vpa-label');
          const upiVpaText = document.getElementById('upi-vpa-text');
          const payableAmount = '<?php echo number_format($grandPayable, 2); ?>';

          function syncPaymentMethod() {
               if (upiRadio && upiRadio.checked) {
                    if (upiPanel) upiPanel.style.display = 'block';
                    if (cardUpi) cardUpi.classList.add('payment-option-card--active');
                    if (cardCod) cardCod.classList.remove('payment-option-card--active');
                    if (orderBtnText) orderBtnText.textContent = 'Confirm & Place UPI Order • ₹' + payableAmount;
               } else {
                    if (upiPanel) upiPanel.style.display = 'none';
                    if (cardCod) cardCod.classList.add('payment-option-card--active');
                    if (cardUpi) cardUpi.classList.remove('payment-option-card--active');
                    if (orderBtnText) orderBtnText.textContent = 'Confirm & Place Cash on Delivery Order • ₹' + payableAmount;
               }
          }

          function selectMethod(method) {
               if (method === 'upi') {
                    if (upiRadio) upiRadio.checked = true;
                    if (codRadio) codRadio.checked = false;
               } else {
                    if (codRadio) codRadio.checked = true;
                    if (upiRadio) upiRadio.checked = false;
               }
               syncPaymentMethod();
          }

          if (cardCod) {
               cardCod.addEventListener('click', function () {
                    selectMethod('cod');
               });
          }
          if (cardUpi) {
               cardUpi.addEventListener('click', function () {
                    selectMethod('upi');
               });
          }

          if (codRadio) codRadio.addEventListener('change', syncPaymentMethod);
          if (upiRadio) upiRadio.addEventListener('change', syncPaymentMethod);

          // Initial sync
          syncPaymentMethod();

          if (copyVpaBtn && upiVpaText) {
               copyVpaBtn.addEventListener('click', function () {
                    const vpa = upiVpaText.textContent.trim();
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                         navigator.clipboard.writeText(vpa).then(function () {
                              if (copyVpaLabel) copyVpaLabel.textContent = 'Copied! ✓';
                              setTimeout(function () {
                                   if (copyVpaLabel) copyVpaLabel.textContent = 'Copy';
                              }, 2500);
                         });
                    } else {
                         const tempInput = document.createElement('input');
                         tempInput.value = vpa;
                         document.body.appendChild(tempInput);
                         tempInput.select();
                         document.execCommand('copy');
                         document.body.removeChild(tempInput);
                         if (copyVpaLabel) copyVpaLabel.textContent = 'Copied! ✓';
                         setTimeout(function () {
                              if (copyVpaLabel) copyVpaLabel.textContent = 'Copy';
                         }, 2500);
                    }
               });
          }

          function updatePhoneStatus() {
               if (!phoneInput) return;
               let raw = phoneInput.value.replace(/\D/g, '');
               if (raw.length === 12 && raw.startsWith('91')) {
                    raw = raw.substring(2);
               } else if (raw.length === 11 && raw.startsWith('0')) {
                    raw = raw.substring(1);
               }
               phoneInput.value = raw;
               const len = raw.length;
               if (len === 0) {
                    phoneCounter.textContent = '';
                    phoneHint.style.color = '';
                    phoneHint.textContent = 'Enter 10-digit mobile number (or 7 to 15 digits).';
                    phoneInput.setCustomValidity('Please enter your contact phone number (7 to 15 digits).');
               } else if (len === 10) {
                    phoneCounter.textContent = '10 digits (Standard Indian Mobile) ✓';
                    phoneCounter.style.color = '#2e7d32';
                    phoneHint.style.color = '#2e7d32';
                    phoneHint.textContent = 'Valid 10-digit mobile number for order & delivery SMS.';
                    phoneInput.setCustomValidity('');
               } else if (len >= 7 && len <= 15) {
                    phoneCounter.textContent = len + ' digits entered ✓';
                    phoneCounter.style.color = '#2e7d32';
                    phoneHint.style.color = '#2e7d32';
                    phoneHint.textContent = 'Valid phone number for delivery updates.';
                    phoneInput.setCustomValidity('');
               } else if (len < 7) {
                    phoneCounter.textContent = len + '/15 (min 7 required)';
                    phoneCounter.style.color = '#c62828';
                    phoneHint.style.color = '#c62828';
                    phoneHint.textContent = 'Too short: please enter at least 7 digits (10 digits for Indian mobile).';
                    phoneInput.setCustomValidity('Phone number must contain at least 7 digits.');
               } else {
                    phoneCounter.textContent = len + '/15 (max 15 allowed)';
                    phoneCounter.style.color = '#c62828';
                    phoneHint.style.color = '#c62828';
                    phoneHint.textContent = 'Too long: phone number cannot exceed 15 digits.';
                    phoneInput.setCustomValidity('Phone number cannot exceed 15 digits.');
               }
          }

          document.querySelectorAll('.saved-addr-chip').forEach(function(chip) {
               chip.addEventListener('click', function() {
                    document.querySelectorAll('.saved-addr-chip').forEach(function(c) { c.classList.remove('is-selected'); });
                    this.classList.add('is-selected');
                    const addrText = this.getAttribute('data-address');
                    const phoneText = this.getAttribute('data-phone');
                    const addrEl = document.getElementById('delivery-address');
                    const phoneEl = document.getElementById('delivery-phone');
                    if (addrEl && addrText) addrEl.value = addrText;
                    if (phoneEl && phoneText) {
                         phoneEl.value = phoneText;
                         phoneEl.dispatchEvent(new Event('input'));
                    }
               });
          });

          if (phoneInput) {
               phoneInput.addEventListener('input', updatePhoneStatus);
               phoneInput.addEventListener('change', updatePhoneStatus);
               updatePhoneStatus();
          }

          if (form) {
               form.addEventListener('submit', function (e) {
                    updatePhoneStatus();
                    if (!form.checkValidity()) {
                         e.preventDefault();
                         form.reportValidity();
                         return;
                    }
                    if (submitBtn) {
                         submitBtn.disabled = true;
                         submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> <span>Securing your order, please wait...</span>';
                    }
               });
          }
     });
     </script>
</body>

</html>