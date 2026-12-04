<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/order_fulfillment.php';
require_once dirname(__DIR__) . '/app/order_payments.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';
require_once dirname(__DIR__) . '/app/inventory.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$fulfillmentAvailable = orderFulfillmentSchemaAvailable($conn);
$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
     $submittedToken = $_POST['csrf_token'] ?? null;
     if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
          http_response_code(403);
          exit('Your session expired. Refresh the page and try again.');
     }

     $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
     $newStatus = $_POST['new_status'] ?? '';

     if ($orderId === false || $orderId < 1 || $newStatus !== 'completed') {
          http_response_code(400);
          exit('Invalid order status update.');
     }

     $adminEmail = $_SESSION['admin_email'] ?? null;
     if (!is_string($adminEmail) || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
          http_response_code(403);
          exit('Your administrator session is invalid. Sign in again.');
     }

     if (!$fulfillmentAvailable || !$accountingSchemaAvailable) {
          http_response_code(503);
          exit('COD collection confirmation requires fulfillment tracking and accounting-reporting ledgers.');
     }

     $transactionStarted = false;
     $paymentEmailKey = null;
     try {
          $conn->begin_transaction();
          $transactionStarted = true;
          $group = lockOrderFulfillmentGroup($conn, $orderId);
          if ($group === null) {
               $conn->rollback();
               $_SESSION['admin_order_message'] = 'The order was not found.';
          } elseif (!orderPaymentGroupStatus($group)['consistent']) {
               $conn->rollback();
               $_SESSION['admin_order_message'] = 'The order group has mixed payment statuses and needs review.';
          } elseif (!orderPaymentGroupCanConfirmCodCollected($group)) {
               $conn->rollback();
               $_SESSION['admin_order_message'] = 'COD can be confirmed only after every line in the order group is delivered and payment is still pending.';
          } elseif (!confirmCodPaymentGroup($conn, $group, $adminEmail)) {
               throw new RuntimeException('Not every COD order line was updated.');
          } else {
               $representative = $group[0];
               $notificationGroupId = (int) $representative['order_id'] > 0
                    ? (int) $representative['order_id']
                    : (int) $representative['id'];
               storeNotificationOrderPaymentCompleted(
                    $conn,
                    (int) $representative['user_id'],
                    $notificationGroupId
               );
               $paymentEmailKey = storeNotificationQueueOrderEmailSafely(
                    $conn,
                    (int) $representative['user_id'],
                    $notificationGroupId,
                    'payment_completed'
               );
               logAdminActivity(
                    $conn,
                    $adminEmail,
                    'order_payment_confirmed',
                    'order',
                    $notificationGroupId,
                    "Confirmed COD payment collection for order group #{$notificationGroupId}"
               );
               $conn->commit();
               $transactionStarted = false;
               $_SESSION['admin_order_message'] = 'COD collection confirmed for the delivered order group.';
          }
     } catch (Throwable $error) {
          if ($transactionStarted) {
               $conn->rollback();
          }
          error_log('Admin COD collection confirmation failed: ' . get_class($error));
          $_SESSION['admin_order_message'] = 'COD collection could not be confirmed. No partial order-group update was committed.';
     }
     if ($paymentEmailKey !== null) {
          storeNotificationDeliverOrderEmail($conn, $paymentEmailKey);
     }

     header("Location: view_orders.php");
     exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_fulfillment'])) {
     if (!$fulfillmentAvailable) {
          http_response_code(503);
          exit('Order fulfillment is not enabled on this database.');
     }

     if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
          http_response_code(403);
          exit('Your session expired. Refresh the page and try again.');
     }

     $orderLineId = filter_input(INPUT_POST, 'order_line_id', FILTER_VALIDATE_INT);
     $newStatus = $_POST['fulfillment_status'] ?? null;
     if (
          $orderLineId === false ||
          $orderLineId === null ||
          $orderLineId < 1 ||
          !is_string($newStatus) ||
          !in_array($newStatus, ORDER_FULFILLMENT_STATUSES, true)
     ) {
          http_response_code(400);
          exit('Invalid fulfillment status update.');
     }

     $transactionStarted = false;
     $orderEmailKey = null;
     try {
          $conn->begin_transaction();
          $transactionStarted = true;
          $group = lockOrderFulfillmentGroup($conn, $orderLineId);
          if ($group === null) {
               $conn->rollback();
               $_SESSION['admin_order_message'] = 'The order was not found.';
          } else {
               $groupStatus = orderFulfillmentGroupStatus($group);
               if (!$groupStatus['consistent']) {
                    $conn->rollback();
                    $_SESSION['admin_order_message'] = 'The order group has inconsistent fulfillment statuses and needs review.';
               } elseif (!in_array($newStatus, orderFulfillmentNextStatuses($groupStatus['status']), true)) {
                    $conn->rollback();
                    $_SESSION['admin_order_message'] = 'That fulfillment transition is not allowed.';
               } elseif (!updateOrderFulfillmentGroup($conn, $group, $newStatus)) {
                    throw new RuntimeException('Not every line in the order group was updated.');
               } else {
                   $representative = $group[0];
                   $notificationGroupId = (int) $representative['order_id'] > 0
                        ? (int) $representative['order_id']
                        : (int) $representative['id'];

                   if ($newStatus === 'cancelled') {
                        foreach ($group as $line) {
                             $pId = (int) ($line['unified_product_id'] ?? $line['product_id']);
                             $qty = (int) ($line['quantity'] ?? 0);
                             if ($pId > 0 && $qty > 0) {
                                  inventoryRestoreStock($conn, $pId, $qty, (string) $notificationGroupId, is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin', "Admin order cancellation (#{$notificationGroupId})");
                             }
                        }
                   }

                   storeNotificationOrderStatus(
                        $conn,
                        (int) $representative['user_id'],
                        $notificationGroupId,
                        $newStatus
                   );
                   if (in_array($newStatus, ['shipped', 'delivered', 'cancelled'], true)) {
                        $orderEmailKey = storeNotificationQueueOrderEmailSafely(
                             $conn,
                             (int) $representative['user_id'],
                             $notificationGroupId,
                             $newStatus
                        );
                   }
                   $adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
                   logAdminActivity(
                        $conn,
                        $adminActor,
                        'order_fulfillment_updated',
                        'order',
                        $notificationGroupId,
                        "Updated order group #{$notificationGroupId} fulfillment status from '{$groupStatus['status']}' to '{$newStatus}'"
                   );
                   $conn->commit();
                    $transactionStarted = false;
                    $_SESSION['admin_order_message'] = 'Fulfillment status updated for the order group.';
               }
          }
     } catch (Throwable $error) {
          if ($transactionStarted) {
               $conn->rollback();
          }
          error_log('Admin fulfillment status update failed: ' . get_class($error));
          $_SESSION['admin_order_message'] = 'Fulfillment status could not be updated. No partial order-group update was committed.';
     }
     if ($orderEmailKey !== null) {
          storeNotificationDeliverOrderEmail($conn, $orderEmailKey);
     }

     header('Location: view_orders.php');
     exit();
}

$adminOrderMessage = is_string($_SESSION['admin_order_message'] ?? null)
     ? $_SESSION['admin_order_message']
     : '';
unset($_SESSION['admin_order_message']);

// Fetch orders
$fulfillmentSelect = $fulfillmentAvailable ? 'o.fulfillment_status' : 'NULL AS fulfillment_status';
$query = "
SELECT o.id AS order_line_id, o.order_id AS group_order_id, o.user_id, u.username AS customer_name,
     c.address AS delivery_address, c.phone AS delivery_phone, o.product_id, o.quantity, o.total_price,
     o.product_table, o.payment_method, o.payment_status, $fulfillmentSelect, o.order_date, o.customer_deleted_at,
     COALESCE(o.product_name_snapshot, s.name, p.name, 'Product no longer available') AS product_name,
     COALESCE(o.product_image_snapshot, s.product_img, p.product_img) AS product_image
FROM orders o
LEFT JOIN users u ON u.id = o.user_id
LEFT JOIN cod c ON c.order_id = o.id AND c.user_id = o.user_id
LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
ORDER BY o.order_date DESC";

try {
     $result = $conn->query($query);
} catch (mysqli_sql_exception $error) {
     error_log('Admin order list query failed: database error ' . $error->getCode());
     http_response_code(500);
     exit('Orders could not be loaded. Please try again later.');
}
$orderRows = $result->fetch_all(MYSQLI_ASSOC);
$paymentGroups = [];
foreach ($orderRows as $orderRow) {
     $groupKey = (int) $orderRow['group_order_id'] > 0
          ? 'order:' . (int) $orderRow['user_id'] . ':' . (int) $orderRow['group_order_id']
          : 'line:' . (int) $orderRow['order_line_id'];
     $paymentGroups[$groupKey]['lines'][] = $orderRow;
}
foreach ($paymentGroups as &$paymentGroup) {
     $paymentGroup['payment_status'] = orderPaymentGroupStatus($paymentGroup['lines']);
     $paymentGroup['fulfillment_status'] = orderFulfillmentGroupStatus($paymentGroup['lines']);
     $paymentGroup['can_confirm_cod'] = $accountingSchemaAvailable
          && $paymentGroup['fulfillment_status']['consistent']
          && orderPaymentGroupCanConfirmCodCollected($paymentGroup['lines']);
}
unset($paymentGroup);
$paymentActionsRendered = [];
?>

<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>View Orders | Vaarsa Admin</title>
     <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="../css/app.css?v=20261024.4">
     <link rel="stylesheet" href="../css/all.min.css">
     <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
</head>

<body class="admin-page">

     <header class="admin-toolbar" role="banner">
          <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard"><img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa"><span>ADMIN DESK</span></a>
          <nav aria-label="Admin navigation">
               <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
               <a href="view_orders.php" aria-current="page"><i class="fa-solid fa-receipt"></i> Orders</a>
               <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
               <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
               <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

               <div class="admin-nav-dropdown">
                    <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                         <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                    </button>
                    <div class="admin-nav-dropdown-menu">
                         <a href="order_returns.php"><i class="fa-solid fa-rotate-left"></i> Returns &amp; Replacements</a>
                         <a href="reports.php"><i class="fa-solid fa-chart-line"></i> Sales &amp; Profit</a>
                         <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                         <a href="reviews.php"><i class="fa-solid fa-star"></i> Customer Reviews</a>
                         <a href="system_health.php"><i class="fa-solid fa-server"></i> System Health &amp; Backup</a>
                         <a href="admin_users.php"><i class="fa-solid fa-user-shield"></i> Admin Staff &amp; Roles</a>
                         <a href="email_monitor.php"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
                         <a href="catalog_links.php"><i class="fa-solid fa-tags"></i> Shop Links</a>
                         <a href="view_contact_messages.php"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
               </div>

               <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
               <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
          </nav>
     </header>
     <main class="admin-content">
     <div class="admin-page-heading">
          <div><p class="admin-kicker"><i class="fa-solid fa-truck-ramp-box"></i> Order management</p><h1>Orders</h1><p>Review each order line, the customer account and recorded COD delivery details, then update allowed fulfillment or payment actions. Delivery details appear only when saved for that order line.</p></div>
          <div><a href="dashboard.php" class="button"><i class="fa-solid fa-arrow-left"></i> Dashboard</a></div>
     </div>
     <?php if ($adminOrderMessage !== ''): ?>
          <p role="status"><?= htmlspecialchars($adminOrderMessage, ENT_QUOTES, 'UTF-8') ?></p>
     <?php endif; ?>
     <?php if (!$fulfillmentAvailable): ?>
          <p role="status">Fulfillment management is not enabled until the Task 5 database migration is applied.</p>
     <?php endif; ?>
     <div class="admin-table-wrap admin-table-wrap--orders" role="region" aria-label="Orders table" tabindex="0">
     <table>
          <thead>
          <tr>
               <th scope="col">Customer Order</th>
               <th scope="col">Order Line</th>
               <th scope="col">Customer</th>
               <th scope="col">Delivery Details</th>
               <th scope="col">Product Name</th>
               <th scope="col">Image</th>
               <th scope="col">Quantity</th>
               <th scope="col">Unit Price</th>
               <th scope="col">Total Price</th>
               <th scope="col">Payment Method</th>
               <th scope="col">Payment Status</th>
               <th scope="col">Fulfillment</th>
               <th scope="col">Date</th>
               <th scope="col">Customer History</th>
               <th scope="col">Documents</th>
          </tr>
          </thead>
          <tbody>
          <?php foreach ($orderRows as $row): ?>
               <?php
               $paymentGroupKey = (int) $row['group_order_id'] > 0
                    ? 'order:' . (int) $row['user_id'] . ':' . (int) $row['group_order_id']
                    : 'line:' . (int) $row['order_line_id'];
               $paymentGroup = $paymentGroups[$paymentGroupKey];
               ?>
               <tr>
                    <td><?= (int) $row['group_order_id'] > 0
                         ? '#' . (int) $row['group_order_id']
                         : 'Legacy line #' . (int) $row['order_line_id'] ?></td>
                    <td><?= (int) $row['order_line_id'] ?></td>
                    <td>
                         <strong><?= htmlspecialchars($row['customer_name'] ?? 'Account unavailable', ENT_QUOTES, 'UTF-8') ?></strong>
                         <small>Customer ID <?= (int) $row['user_id'] ?></small>
                    </td>
                    <td class="admin-order-delivery">
                         <?php if ($row['delivery_address'] !== null): ?>
                              <span><?= nl2br(htmlspecialchars($row['delivery_address'], ENT_QUOTES, 'UTF-8')) ?></span>
                              <small>Phone: <?= htmlspecialchars($row['delivery_phone'] ?? 'Not recorded', ENT_QUOTES, 'UTF-8') ?></small>
                         <?php else: ?>
                              <span>No COD delivery details recorded</span>
                         <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['product_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                         <?php if (!empty($row['product_image'])): ?>
                              <img src="../<?= htmlspecialchars($row['product_image'], ENT_QUOTES, 'UTF-8') ?>" alt="Product Image">
                         <?php else: ?>
                              N/A
                         <?php endif; ?>
                    </td>
                    <td><?= (int) $row['quantity'] ?></td>
                    <td>₹<?= number_format($row['total_price'], 2) ?></td>
                    <td>₹<?= number_format($row['total_price'] * $row['quantity'], 2) ?></td>
                    <td>
                         <?php if (strtolower((string) $row['payment_method']) === 'upi'): ?>
                              <span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:999px; font-size:11px; font-weight:700; background:#e6f4ea; color:#137333;">
                                   <i class="fa-solid fa-qrcode" aria-hidden="true"></i> UPI QR
                              </span>
                         <?php else: ?>
                              <span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:999px; font-size:11px; font-weight:700; background:#f1f3ee; color:#2e382b;">
                                   <i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> COD
                              </span>
                         <?php endif; ?>
                    </td>
                    <td>
                         <?php if (!$paymentGroup['payment_status']['consistent']): ?>
                              Payment status needs review
                         <?php elseif (
                              $paymentGroup['can_confirm_cod']
                              && !isset($paymentActionsRendered[$paymentGroupKey])
                         ): ?>
                              <?php $paymentActionsRendered[$paymentGroupKey] = true; ?>
                              <form method="POST" style="margin:0;">
                                   <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                   <input type="hidden" name="order_id" value="<?= (int) $row['order_line_id'] ?>">
                                   <input type="hidden" name="new_status" value="completed">
                                   <button type="submit" name="update_status" class="btn-complete"><i class="fa-solid fa-circle-check"></i> Confirm COD collected</button>
                              </form>
                         <?php elseif ($row['payment_status'] === 'pending'): ?>
                              <?= $row['fulfillment_status'] === 'cancelled'
                                   ? 'Pending (order cancelled)'
                                   : ($row['payment_method'] === 'cod'
                                        ? 'Pending (confirm after delivery)'
                                        : 'Pending') ?>
                         <?php elseif ($row['fulfillment_status'] === 'cancelled'): ?>
                              Completed (cancelled; review refund)
                         <?php else: ?>
                              <?= htmlspecialchars(ucfirst($row['payment_status']), ENT_QUOTES, 'UTF-8') ?>
                         <?php endif; ?>
                    </td>
                    <td>
                         <?php if ($fulfillmentAvailable): ?>
                         <form method="POST" style="margin:0;">
                              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                              <input type="hidden" name="order_line_id" value="<?= (int) $row['order_line_id'] ?>">
                              <label for="fulfillment-<?= (int) $row['order_line_id'] ?>">Fulfillment</label>
                              <select id="fulfillment-<?= (int) $row['order_line_id'] ?>" name="fulfillment_status" required>
                                   <option value="" selected><?= htmlspecialchars(orderFulfillmentStatusLabel($row['fulfillment_status']), ENT_QUOTES, 'UTF-8') ?></option>
                                   <?php foreach (orderFulfillmentNextStatuses($row['fulfillment_status']) as $nextStatus): ?>
                                        <option value="<?= htmlspecialchars($nextStatus, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($nextStatus), ENT_QUOTES, 'UTF-8') ?></option>
                                   <?php endforeach; ?>
                              </select>
                              <?php if (orderFulfillmentNextStatuses($row['fulfillment_status']) !== []): ?>
                                   <button type="submit" name="update_fulfillment">Update</button>
                              <?php endif; ?>
                         </form>
                         <?php else: ?>
                              Not enabled
                         <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['order_date'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $row['customer_deleted_at'] === null ? 'Visible' : 'Removed by customer' ?></td>
                    <td>
                         <?php
                         $docOrderId = (int) $row['group_order_id'] > 0 ? (int) $row['group_order_id'] : (int) $row['order_line_id'];
                         ?>
                         <div style="display:flex; flex-direction:column; gap:4px;">
                              <a href="print_invoice.php?order_id=<?= $docOrderId ?>" target="_blank" class="button" style="padding:3px 7px; font-size:11px; background:#f7f5ed; color:var(--adm-primary); border:1px solid var(--adm-line); text-decoration:none; display:inline-flex; align-items:center; gap:4px; border-radius:4px;" title="Print Official Tax Invoice">
                                   <i class="fa-solid fa-file-invoice"></i> Invoice
                              </a>
                              <a href="print_packing_slip.php?order_id=<?= $docOrderId ?>" target="_blank" class="button" style="padding:3px 7px; font-size:11px; background:#fdfbf7; color:var(--adm-ink); border:1px solid var(--adm-line); text-decoration:none; display:inline-flex; align-items:center; gap:4px; border-radius:4px;" title="Print Warehouse Packing Slip">
                                   <i class="fa-solid fa-box-open"></i> Slip
                              </a>
                         </div>
                    </td>
               </tr>
          <?php endforeach; ?>
          </tbody>
     </table>
     </div>
     </main>

</body>

</html>