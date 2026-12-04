<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/catalog.php';
require_once __DIR__ . '/app/coupons.php';
require_once __DIR__ . '/app/shipping.php';
app_session_start();

$user_id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$isStoreCustomer = $user_id !== false && $user_id !== null && $user_id > 0;
$csrfToken = sessionCsrfToken();
$username = "";
$email = "";

if ($isStoreCustomer) {
     $stmt = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
     $stmt->bind_param("i", $user_id);
     $stmt->execute();
     $result = $stmt->get_result();
     if ($result->num_rows === 1) {
          $row = $result->fetch_assoc();
          $username = $row['username'];
          $email = $row['email'];
     } else {
          unset($_SESSION['user_id'], $_SESSION['username']);
          redirect(customerLoginUrl('cart.php'));
     }
     $stmt->close();
}

// Resolve legacy cart identities through the migration map and refresh server prices.
$cart = normalizeCatalogCart($conn, isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : []);
$_SESSION['cart'] = $cart;
$totalAmount = 0;
$cartHasUnavailable = false;
foreach ($cart as $item) {
     if (!($item['catalog_available'] ?? false)) {
          $cartHasUnavailable = true;
          continue;
     }
     $totalAmount += (float) $item['price'] * (int) $item['quantity'];
}

// Handle Coupon Application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'apply_coupon') {
     if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
          $_SESSION['cart_error'] = 'Your session expired. Refresh the page and try again.';
          redirect('cart.php');
     }
     $code = trim((string) ($_POST['coupon_code'] ?? ''));
     $couponRateIdentifier = $isStoreCustomer ? ('user_' . $user_id) : 'guest';
     if (rateLimiterIsBlocked($conn, 'customer_coupon', $couponRateIdentifier)) {
          http_response_code(429);
          $_SESSION['cart_error'] = 'Too many coupon attempts. Please wait 15 minutes before trying again.';
          redirect('cart.php');
     }

     $valRes = validateCouponDiscount($conn, $code, $totalAmount, $isStoreCustomer ? (int) $user_id : null);
     if ($valRes['valid']) {
          $_SESSION['applied_coupon'] = $valRes;
          $_SESSION['cart_message'] = $valRes['message'];
          rateLimiterReset($conn, 'customer_coupon', $couponRateIdentifier);
     } else {
          rateLimiterHit($conn, 'customer_coupon', $couponRateIdentifier);
          $_SESSION['cart_error'] = $valRes['error'];
     }
     redirect('cart.php');
}

// Handle Coupon Removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_coupon') {
     if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
          $_SESSION['cart_error'] = 'Your session expired. Refresh the page and try again.';
          redirect('cart.php');
     }
     unset($_SESSION['applied_coupon']);
     $_SESSION['cart_message'] = 'Coupon code removed.';
     redirect('cart.php');
}

// Handle item removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_index'])) {
     if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null)) {
          header('Content-Type: application/json');
          http_response_code(403);
          echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
          exit;
     }

     $removeIndex = is_string($_POST['remove_index']) ? filter_var($_POST['remove_index'], FILTER_VALIDATE_INT) : false;
     if ($removeIndex !== false && $removeIndex >= 0 && isset($_SESSION['cart'][$removeIndex])) {
          unset($_SESSION['cart'][$removeIndex]);
          $_SESSION['cart'] = array_values($_SESSION['cart']);
          header('Content-Type: application/json');
          echo json_encode(['success' => true]);
          exit;
     }
     header('Content-Type: application/json');
     http_response_code(400);
     echo json_encode(['success' => false, 'message' => 'The selected item is not in your cart.']);
     exit;
}

$cartMessage = is_string($_SESSION['cart_message'] ?? null) ? $_SESSION['cart_message'] : '';
$cartError = is_string($_SESSION['cart_error'] ?? null) ? $_SESSION['cart_error'] : '';
unset($_SESSION['cart_message'], $_SESSION['cart_error']);

// Sync applied coupon with current totalAmount
$appliedCoupon = $_SESSION['applied_coupon'] ?? null;
$discountAmount = 0.0;
if (is_array($appliedCoupon) && isset($appliedCoupon['code'])) {
     $recheck = validateCouponDiscount($conn, (string) $appliedCoupon['code'], $totalAmount, $isStoreCustomer ? (int) $user_id : null);
     if ($recheck['valid']) {
          $appliedCoupon = $recheck;
          $_SESSION['applied_coupon'] = $recheck;
          $discountAmount = (float) $recheck['discount_amount'];
     } else {
          unset($_SESSION['applied_coupon']);
          $appliedCoupon = null;
          if ($cartError === '') {
               $cartError = 'Applied coupon was removed: ' . $recheck['error'];
          }
     }
}
$shippingInfo = calculateShippingFee($conn, $totalAmount);
$shippingFee = $shippingInfo['fee'];
$payableAmount = max(0.0, $totalAmount - $discountAmount + $shippingFee);
?>

<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Shopping Cart</title>
     <link rel="icon" href="img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="stylesheet" href="css/comman.css?v=20261021.6">
     <link rel="stylesheet" href="css/app.css?v=20261021.6">
     <link rel="stylesheet" href="css/cart.css?v=20261126.1">
     <link rel="stylesheet" href="css/all.min.css">
     <link rel="stylesheet" href="css/store-header.css?v=20261024.3">
</head>

<body class="cart-page">
     <?php
     $storeHeaderActive = 'cart';
     require __DIR__ . '/app/views/store_header.php';
     ?>

     <div class="cart-container">
          <h2 class="cart-header">Your Shopping Cart</h2>
          <?php if ($cartMessage !== ''): ?>
               <p class="cart-notice" role="status" style="background:#edf5ee;border:1px solid #c9ddce;border-left:5px solid #1e3822;padding:12px 18px;border-radius:8px;color:#1b5e39;font-weight:600;margin:0 0 20px;display:flex;align-items:center;gap:10px;">
                    <i class="fa-solid fa-circle-check"></i> <span><?php echo htmlspecialchars($cartMessage, ENT_QUOTES, 'UTF-8'); ?></span>
               </p>
          <?php endif; ?>
          <?php if ($cartError !== ''): ?>
               <p class="cart-notice" role="alert" style="background:#fef2f2;border:1px solid #fecaca;border-left:5px solid #dc2626;padding:12px 18px;border-radius:8px;color:#991b1b;font-weight:600;margin:0 0 20px;display:flex;align-items:center;gap:10px;">
                    <i class="fa-solid fa-triangle-exclamation"></i> <span><?php echo htmlspecialchars($cartError, ENT_QUOTES, 'UTF-8'); ?></span>
               </p>
          <?php endif; ?>
          <?php if (empty($cart)): ?>
               <div class="cart-empty-state">
                    <div class="cart-empty-icon">
                         <i class="fa-solid fa-basket-shopping" aria-hidden="true"></i>
                    </div>
                    <h3>Your Pantry Basket is Empty</h3>
                    <p>You haven't added any handcrafted, cold-pressed essentials to your basket yet.</p>
                    <a href="shopping.php" class="cart-empty-btn">
                         <span>Explore Fresh Harvest</span>
                         <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
               </div>
          <?php else: ?>
               <!-- Free Delivery Progress Bar -->
               <div class="cart-shipping-banner" style="margin: 0 0 20px; padding: 14px 18px; border-radius: 10px; background: <?= $shippingInfo['is_free'] ? '#ecfdf5' : '#f0fdf4' ?>; border: 1px solid <?= $shippingInfo['is_free'] ? '#a7f3d0' : '#bbf7d0' ?>;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
                         <span style="font-size: 13.5px; font-weight: 600; color: #166534;">
                              <?php if ($shippingInfo['is_free']): ?>
                                   <i class="fa-solid fa-gift" style="color: #059669; margin-right: 6px;"></i> Congratulations! Your order qualifies for <strong>FREE Delivery</strong>!
                              <?php else: ?>
                                   <i class="fa-solid fa-truck-fast" style="color: #059669; margin-right: 6px;"></i> Add <strong>₹<?= number_format($shippingInfo['amount_needed'], 2) ?></strong> more to unlock <strong>FREE Delivery</strong>!
                              <?php endif; ?>
                         </span>
                         <span style="font-size: 12px; color: #15803d; font-weight: 700;">Free at ₹<?= number_format($shippingInfo['threshold'], 0) ?></span>
                    </div>
                    <div style="width: 100%; height: 7px; background: #dcfce7; border-radius: 10px; overflow: hidden;">
                         <div style="width: <?= $shippingInfo['progress_percentage'] ?>%; height: 100%; background: linear-gradient(90deg, #10b981, #059669); border-radius: 10px; transition: width 0.3s ease;"></div>
                    </div>
               </div>

               <div class="cart-table-wrap">
               <table class="cart-table">
                    <thead>
                         <tr>
                              <th>Image</th>
                              <th>Product</th>
                              <th>Price</th>
                              <th>Quantity</th>
                              <th>Total</th>
                              <th>Remove</th>
                         </tr>
                    </thead>
                    <tbody id="cart-body">
                         <?php foreach ($cart as $index => $item): ?>
                              <tr data-cart-index="<?php echo (int) $index; ?>">
                                   <td><?php if (!empty($item['product_img'])): ?><img src="<?php echo htmlspecialchars(catalogDisplayImagePath((string) $item['product_img']), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($item['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" width="80"><?php endif; ?></td>
                                   <td data-cart-name><?php echo htmlspecialchars($item['name'] ?? 'Unavailable cart item', ENT_QUOTES, 'UTF-8'); ?></td>
                                   <td><?php if ($item['catalog_available'] ?? false): ?><span data-cart-unit-price><?php echo number_format((float) $item['price'], 2); ?></span> ₹<?php else: ?>Unavailable<?php endif; ?></td>
                                   <td>
                                        <div class="cart-qty-stepper">
                                             <button type="button" class="cart-qty-btn cart-qty-minus" data-index="<?php echo $index; ?>" aria-label="Decrease quantity">−</button>
                                             <input type="number" name="quantities[<?php echo $index; ?>]"
                                                  value="<?php echo (int) ($item['quantity'] ?? 0); ?>" min="1" max="100" class="quantity-input"
                                                  data-index="<?php echo $index; ?>" aria-label="Quantity for <?php echo htmlspecialchars($item['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                             <button type="button" class="cart-qty-btn cart-qty-plus" data-index="<?php echo $index; ?>" aria-label="Increase quantity">+</button>
                                        </div>
                                   </td>

                                   <td><?php if ($item['catalog_available'] ?? false): ?><span data-cart-line-total><?php echo number_format((float) $item['price'] * (int) $item['quantity'], 2); ?></span> ₹<?php else: ?>—<?php endif; ?></td>
                                   <td>
                                        <button class="remove-btn" data-index="<?php echo $index; ?>">❌</button>
                                   </td>
                              </tr>
                         <?php endforeach; ?>
                    </tbody>
               </table>
               </div>

               <!-- Promotional Discount Coupon Box -->
               <div class="cart-coupon-box" style="margin:25px 0 15px; padding:18px 22px; background:#faf8f2; border:1px dashed #d5c8ad; border-radius:12px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:16px;">
                    <div>
                         <h4 style="margin:0 0 4px; font-family:'Playfair Display',serif; color:#1e3822; font-size:17px;">
                              <i class="fa-solid fa-ticket" style="color:#bc862f; margin-right:6px;"></i> Have a Promo Code?
                         </h4>
                         <p style="margin:0; font-size:13px; color:#5c6b5e;">Try code <code style="background:#e9f0ea; padding:2px 6px; border-radius:4px; font-weight:700; color:#1e3822;">VAARSA10</code> (10% off) or <code style="background:#e9f0ea; padding:2px 6px; border-radius:4px; font-weight:700; color:#1e3822;">ORGANIC50</code> (₹50 off on ₹300+)</p>
                    </div>
                    <?php if ($appliedCoupon): ?>
                         <div style="display:flex; align-items:center; gap:12px;">
                              <span style="background:#1e3822; color:#fff; padding:6px 14px; border-radius:30px; font-weight:700; font-size:13.5px; letter-spacing:0.5px; display:inline-flex; align-items:center; gap:6px;">
                                   <i class="fa-solid fa-circle-check" style="color:#6ee7b7;"></i> <?= htmlspecialchars($appliedCoupon['code'], ENT_QUOTES, 'UTF-8') ?>
                              </span>
                              <form method="post" action="cart.php" style="margin:0;">
                                   <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                   <input type="hidden" name="action" value="remove_coupon">
                                   <button type="submit" style="background:#ef4444; color:#fff; border:none; padding:7px 14px; border-radius:6px; font-size:13px; font-weight:600; cursor:pointer;"><i class="fa-solid fa-xmark"></i> Remove</button>
                              </form>
                         </div>
                    <?php else: ?>
                         <form method="post" action="cart.php" style="display:flex; gap:8px; margin:0; flex-wrap:wrap;">
                              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                              <input type="hidden" name="action" value="apply_coupon">
                              <input type="text" name="coupon_code" placeholder="Enter coupon code" required style="padding:8px 14px; border:1px solid #c8d3c5; border-radius:8px; font-size:14px; text-transform:uppercase; font-weight:600; min-width:160px;">
                              <button type="submit" style="background:#1e3822; color:#fff; border:none; padding:8px 18px; border-radius:8px; font-weight:600; cursor:pointer;"><i class="fa-solid fa-tag"></i> Apply</button>
                         </form>
                    <?php endif; ?>
               </div>

               <div class="cart-summary">
                    <div style="display:flex; flex-direction:column; gap:6px; text-align:right;">
                         <div style="font-size:15px; color:#5c6b5e;">Subtotal: <span id="subtotal-amount">₹<?= number_format($totalAmount, 2) ?></span></div>
                         <div id="cart-discount-row" style="font-size:15px; color:#15803d; font-weight:600; <?php echo ($discountAmount > 0) ? '' : 'display:none;'; ?>">
                              Promo Discount <span id="cart-discount-label"><?= $appliedCoupon ? '(' . htmlspecialchars($appliedCoupon['code'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></span>: - ₹<span id="discount-amount"><?= number_format($discountAmount, 2) ?></span>
                         </div>
                         <div style="font-size:15px; color:#5c6b5e;">
                              Delivery Charge: <span id="delivery-charge-display"><?php if ($shippingInfo['is_free']): ?><strong style="color:#15803d;">FREE</strong><?php else: ?><strong>₹<?= number_format($shippingFee, 2) ?></strong><?php endif; ?></span>
                         </div>
                         <h3 style="margin:6px 0 0;">Total Payable: <span id="total-amount"><?= number_format($payableAmount, 2) ?></span> ₹</h3>
                    </div>
                    <?php if ($cartHasUnavailable): ?><p role="alert">One or more products are no longer available for checkout. Remove unavailable items to continue.</p><?php endif; ?>
               </div>

               <div class="checkout-panel">
                    <div class="checkout-panel__heading">
                         <p class="store-eyebrow">Secure checkout</p>
                         <h3>Cash on Delivery</h3>
                         <p>Pay when your order arrives. Add your delivery details to place your order.</p>
                    </div>
                    <?php if ($isStoreCustomer): ?>
                         <div class="checkout-panel__actions">
                              <a href="cod_form.php" class="checkout-btn <?php echo $cartHasUnavailable ? 'disabled' : ''; ?>" <?php echo $cartHasUnavailable ? 'aria-disabled="true" onclick="return false;"' : ''; ?>>
                                   Proceed to Checkout <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                              </a>
                         </div>
                    <?php else: ?>
                         <div class="checkout-panel__guest">
                              <p>Your cart is saved. Sign in or create an account when you are ready to enter delivery details and place your order.</p>
                              <div class="checkout-panel__guest-actions">
                                   <a class="checkout-btn" href="<?php echo htmlspecialchars(customerLoginUrl('cart.php'), ENT_QUOTES, 'UTF-8'); ?>">Sign in to continue</a>
                                   <a class="checkout-panel__create-account" href="register.php?return_to=cart.php">Create an account</a>
                              </div>
                         </div>
                    <?php endif; ?>
               </div>
          <?php endif; ?>
     </div>

     <script>
          async function submitCartUpdate(url, values) {
               const response = await fetch(url, {
                    method: "POST",
                    headers: { "Content-Type": "application/x-www-form-urlencoded" },
                    body: new URLSearchParams(values)
               });
               const data = await response.json();
               if (!response.ok || !data.success) {
                    throw new Error(data.message || "The cart could not be updated.");
               }
          }

          document.querySelectorAll(".remove-btn").forEach(function (button) {
               button.addEventListener("click", async function () {
                    try {
                         await submitCartUpdate("cart.php", {
                              remove_index: button.dataset.index,
                              csrf_token: <?php echo json_encode($csrfToken); ?>
                         });
                         window.location.reload();
                    } catch (error) {
                         window.alert(error.message);
                    }
               });
          });

          async function updateCartRow(index, newQty, inputEl) {
               try {
                    const response = await fetch("update_quantity.php", {
                         method: "POST",
                         headers: { "Content-Type": "application/x-www-form-urlencoded" },
                         body: new URLSearchParams({
                              index: index,
                              quantity: newQty,
                              csrf_token: <?php echo json_encode($csrfToken); ?>
                         })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) {
                         throw new Error(data.message || "Quantity could not be updated.");
                    }

                    // Live UI Updates without page reload
                    inputEl.value = newQty;
                    inputEl.defaultValue = newQty;

                    // Update row line total
                    const row = document.querySelector(`tr[data-cart-index="${index}"]`);
                    if (row) {
                         const lineTotalEl = row.querySelector("[data-cart-line-total]");
                         if (lineTotalEl && data.line_total_formatted) {
                              lineTotalEl.textContent = data.line_total_formatted;
                         }
                    }

                    // Update subtotal
                    const subtotalEl = document.getElementById("subtotal-amount");
                    if (subtotalEl && data.subtotal_formatted) {
                         subtotalEl.textContent = "₹" + data.subtotal_formatted;
                    }

                    // Update discount row
                    const discountRow = document.getElementById("cart-discount-row");
                    const discountEl = document.getElementById("discount-amount");
                    if (discountRow && discountEl) {
                         if (data.discount > 0) {
                              discountRow.style.display = "";
                              discountEl.textContent = data.discount_formatted;
                         } else {
                              discountRow.style.display = "none";
                         }
                    }

                    // Update shipping fee
                    const deliveryEl = document.getElementById("delivery-charge-display");
                    if (deliveryEl) {
                         deliveryEl.innerHTML = data.is_free_shipping ? '<strong style="color:#15803d;">FREE</strong>' : `<strong>₹${data.shipping_formatted}</strong>`;
                    }

                    // Update grand total
                    const totalEl = document.getElementById("total-amount");
                    if (totalEl && data.grand_total_formatted) {
                         totalEl.textContent = data.grand_total_formatted;
                    }

                    // Update navigation cart badge
                    const navCartCount = document.getElementById("cart-count");
                    if (navCartCount && data.cart_count !== undefined) {
                         navCartCount.textContent = data.cart_count;
                         navCartCount.style.display = data.cart_count > 0 ? "" : "none";
                    }

                    if (window.showVaarsaToast) {
                         window.showVaarsaToast("Cart updated: Total ₹" + data.grand_total_formatted, "success", 2000);
                    }
               } catch (err) {
                    window.alert(err.message);
                    inputEl.value = inputEl.defaultValue;
               }
          }

          document.querySelectorAll(".quantity-input").forEach(function (input) {
               input.addEventListener("change", function () {
                    const quantity = Number(input.value);
                    if (!Number.isSafeInteger(quantity) || quantity < 1 || quantity > 100) {
                         window.alert("Enter a whole quantity between 1 and 100.");
                         input.value = input.defaultValue;
                         return;
                    }
                    updateCartRow(input.dataset.index, quantity, input);
               });
          });

          document.querySelectorAll(".cart-qty-minus").forEach(function (btn) {
               btn.addEventListener("click", function () {
                    const idx = this.dataset.index;
                    const input = document.querySelector(`.quantity-input[data-index="${idx}"]`);
                    if (!input) return;
                    const current = parseInt(input.value, 10) || 1;
                    if (current > 1) {
                         updateCartRow(idx, current - 1, input);
                    }
               });
          });

          document.querySelectorAll(".cart-qty-plus").forEach(function (btn) {
               btn.addEventListener("click", function () {
                    const idx = this.dataset.index;
                    const input = document.querySelector(`.quantity-input[data-index="${idx}"]`);
                    if (!input) return;
                    const current = parseInt(input.value, 10) || 1;
                    if (current < 100) {
                         updateCartRow(idx, current + 1, input);
                    }
               });
          });
     </script>

</body>

</html>