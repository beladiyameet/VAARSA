<?php
require_once __DIR__ . '/includes/auth.php';
$csrfToken = sessionCsrfToken('admin_csrf_token');
$escapedCsrfToken = htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8');
$productFlash = is_string($_SESSION['admin_product_flash'] ?? null) ? $_SESSION['admin_product_flash'] : '';
unset($_SESSION['admin_product_flash']);

include '../db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';
require_once dirname(__DIR__) . '/app/catalog.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';
require_once dirname(__DIR__) . '/app/inventory.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
$unitCostAvailable = catalogUnitCostSchemaAvailable($conn);
$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);
$showOrderNotifications = storeNotificationSchemaAvailable($conn);
$inventoryAvailable = inventorySchemaAvailable($conn);
$inventorySummary = inventoryGetStockSummary($conn);
$lowStockProducts = inventoryGetLowStockProducts($conn, 10);

$orderMetricsResult = $conn->query(
     "SELECT COUNT(*) AS order_line_count,
             COUNT(DISTINCT CASE
                  WHEN order_id > 0 THEN CONCAT('order:', user_id, ':', order_id)
                  ELSE CONCAT('line:', id)
             END) AS checkout_count,
             COALESCE(SUM(CASE WHEN payment_status = 'completed' AND payment_method IN ('cod', 'upi') THEN total_price * quantity ELSE 0 END), 0) AS collected_value,
             COALESCE(SUM(CASE WHEN payment_status = 'pending' AND payment_method IN ('cod', 'upi') THEN total_price * quantity ELSE 0 END), 0) AS pending_value,
             COALESCE(SUM(payment_status = 'pending' AND payment_method IN ('cod', 'upi')), 0) AS pending_cod_count,
             COALESCE(SUM(payment_status = 'pending'), 0) AS pending_count,
             COALESCE(SUM(payment_status = 'completed'), 0) AS completed_count,
             COALESCE(SUM(payment_status NOT IN ('pending', 'completed') OR payment_status IS NULL), 0) AS review_count,
             COALESCE(SUM(fulfillment_status = 'cancelled' AND payment_status = 'completed'), 0) AS cancelled_paid_count
      FROM orders"
);
$orderMetrics = $orderMetricsResult->fetch_assoc();
if ($accountingSchemaAvailable) {
     $collectionMetricsResult = $conn->query(
          "SELECT
               COALESCE(SUM(c.amount), 0) AS collected_value,
               COALESCE(SUM(CASE WHEN c.id IS NULL THEN o.total_price * o.quantity ELSE 0 END), 0) AS legacy_collected_value
           FROM orders o
           LEFT JOIN cod_collection_events c ON c.order_line_id = o.id
           WHERE o.payment_status = 'completed' AND o.payment_method IN ('cod', 'upi')"
     );
     $collectionMetrics = $collectionMetricsResult->fetch_assoc();
     $orderMetrics['collected_value'] = (float) $collectionMetrics['collected_value'];
     $orderMetrics['legacy_collected_value'] = (float) $collectionMetrics['legacy_collected_value'];
}
$customerMetricsResult = $conn->query(
     "SELECT COUNT(DISTINCT u.id) AS customer_count,
             COUNT(DISTINCT o.user_id) AS ordering_customer_count
      FROM users u
      LEFT JOIN orders o ON o.user_id = u.id"
);
$customerMetrics = $customerMetricsResult->fetch_assoc();
$productMetricsResult = $conn->query(
     "SELECT COUNT(*) AS product_count,
             COALESCE(SUM(is_active = 1), 0) AS active_product_count
      FROM products"
);
$productMetrics = $productMetricsResult->fetch_assoc();
$periodMetricsSql = $accountingSchemaAvailable
     ? "SELECT
          COALESCE(SUM(CASE
               WHEN collected_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                    AND collected_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
               THEN amount ELSE 0
          END), 0) AS recent_value,
          COALESCE(SUM(CASE
               WHEN collected_at >= DATE_SUB(CURDATE(), INTERVAL 59 DAY)
                    AND collected_at < DATE_SUB(CURDATE(), INTERVAL 29 DAY)
               THEN amount ELSE 0
          END), 0) AS previous_value
      FROM cod_collection_events"
     : "SELECT
          COALESCE(SUM(CASE
               WHEN payment_status = 'completed' AND payment_method IN ('cod', 'upi')
                    AND order_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                    AND order_date < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
               THEN total_price * quantity ELSE 0
          END), 0) AS recent_value,
          COALESCE(SUM(CASE
               WHEN payment_status = 'completed' AND payment_method IN ('cod', 'upi')
                    AND order_date >= DATE_SUB(CURDATE(), INTERVAL 59 DAY)
                    AND order_date < DATE_SUB(CURDATE(), INTERVAL 29 DAY)
               THEN total_price * quantity ELSE 0
          END), 0) AS previous_value
      FROM orders";
$periodMetricsResult = $conn->query($periodMetricsSql);
$periodMetrics = $periodMetricsResult->fetch_assoc();
$orderMetrics['recent_value'] = (float) $periodMetrics['recent_value'];
$orderMetrics['previous_value'] = (float) $periodMetrics['previous_value'];
$growthPercent = (float) $orderMetrics['previous_value'] > 0
     ? (((float) $orderMetrics['recent_value'] - (float) $orderMetrics['previous_value']) / (float) $orderMetrics['previous_value']) * 100
     : null;

$trendSql = $accountingSchemaAvailable
     ? "SELECT DATE(collected_at) AS order_day, COALESCE(SUM(amount), 0) AS collected_value
      FROM cod_collection_events
      WHERE collected_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        AND collected_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
      GROUP BY DATE(collected_at)"
     : "SELECT DATE(order_date) AS order_day,
             COALESCE(SUM(total_price * quantity), 0) AS collected_value
      FROM orders
      WHERE payment_status = 'completed'
        AND payment_method IN ('cod', 'upi')
        AND order_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        AND order_date < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
      GROUP BY DATE(order_date)";
$trendResult = $conn->query($trendSql);
$salesByDay = [];
while ($trendRow = $trendResult->fetch_assoc()) {
     $salesByDay[$trendRow['order_day']] = (float) $trendRow['collected_value'];
}
$databaseDateResult = $conn->query('SELECT CURDATE() AS today');
$databaseToday = $databaseDateResult->fetch_assoc()['today'];
$today = DateTimeImmutable::createFromFormat('!Y-m-d', $databaseToday);
if (!$today) {
     throw new RuntimeException('The database returned an invalid current date for the dashboard.');
}
$salesDays = [];
for ($daysAgo = 6; $daysAgo >= 0; $daysAgo--) {
     $day = $today->modify('-' . $daysAgo . ' days')->format('Y-m-d');
     $salesDays[] = ['date' => $day, 'value' => $salesByDay[$day] ?? 0.0];
}
$maximumDailySales = max(array_column($salesDays, 'value'));

$topCollectionJoin = $accountingSchemaAvailable ? 'INNER JOIN cod_collection_events ce ON ce.order_line_id = o.id' : '';
$topSalesExpression = $accountingSchemaAvailable ? 'SUM(ce.amount)' : 'SUM(o.total_price * o.quantity)';
$topProductsResult = $conn->query(
     "SELECT MAX(COALESCE(o.product_name_snapshot, p.name, s.name, 'Product no longer available')) AS product_name,
             SUM(o.quantity) AS units_sold,
             $topSalesExpression AS sales_value
      FROM orders o
      $topCollectionJoin
      LEFT JOIN shopping s ON o.product_table = 'shopping' AND o.product_id = s.id
      LEFT JOIN product_legacy_map lm ON lm.old_table = o.product_table AND lm.old_id = o.product_id
      LEFT JOIN products p ON p.id = COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL))
      WHERE o.payment_status = 'completed'
        AND o.payment_method = 'cod'
      GROUP BY CASE
           WHEN COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL)) IS NOT NULL
                THEN CONCAT('product:', COALESCE(o.unified_product_id, lm.product_id, IF(o.product_table = 'products', o.product_id, NULL)))
           ELSE CONCAT('legacy:', o.product_table, ':', o.product_id)
      END
      ORDER BY sales_value DESC, units_sold DESC
      LIMIT 5"
);
$topProducts = $topProductsResult->fetch_all(MYSQLI_ASSOC);
$fulfillmentMetricsResult = $conn->query(
     "SELECT fulfillment_status, COUNT(*) AS checkout_count
      FROM (
           SELECT
                CASE
                     WHEN order_id > 0 THEN CONCAT('order:', user_id, ':', order_id)
                     ELSE CONCAT('line:', id)
                END AS checkout_key,
                CASE
                     WHEN COUNT(DISTINCT COALESCE(fulfillment_status, '__not_recorded__')) > 1 THEN 'inconsistent'
                     ELSE COALESCE(MAX(fulfillment_status), 'not_recorded')
                END AS fulfillment_status
           FROM orders
           GROUP BY checkout_key
      ) AS checkout_fulfillment
      GROUP BY fulfillment_status"
);
$fulfillmentCounts = [];
while ($fulfillmentRow = $fulfillmentMetricsResult->fetch_assoc()) {
     $fulfillmentCounts[$fulfillmentRow['fulfillment_status']] = (int) $fulfillmentRow['checkout_count'];
}
$knownPaymentLines = (int) $orderMetrics['completed_count'] + (int) $orderMetrics['pending_count'];
$completionRate = $knownPaymentLines > 0
     ? ((int) $orderMetrics['completed_count'] / $knownPaymentLines) * 100
     : 0;
?>

<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Admin Dashboard</title>
     <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
     <link rel="preconnect" href="https://fonts.googleapis.com">
     <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
     <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="../css/app.css?v=20261024.4">
     <link rel="stylesheet" href="../css/all.min.css">
     <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
     <?php if ($showOrderNotifications): ?>
          <link rel="stylesheet" href="../css/order-notifications.css?v=20261024.3">
          <script src="../js/order-notifications.js?v=20261024.1" defer></script>
     <?php endif; ?>
</head>

<body class="admin-page">

     <header class="admin-toolbar" role="banner">
          <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard"><img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa"><span>ADMIN DESK</span></a>
          <nav aria-label="Admin navigation">
               <a href="dashboard.php" aria-current="page"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
               <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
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
          <?php if ($productFlash !== ''): ?><p role="status"><?php echo htmlspecialchars($productFlash, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
          <div class="admin-page-heading">
               <div><p class="admin-kicker"><i class="fa-solid fa-store"></i> Store management</p><h1>Dashboard</h1><p>Manage your catalog and keep your store up to date.</p></div>
               <div>
                    <a href="catalog_links.php" class="button"><i class="fa-solid fa-link"></i> Shop associations</a>
                    <a href="add_product.php" class="button"><i class="fa-solid fa-plus"></i> Add product</a>
               </div>
          </div>

          <?php if ($showOrderNotifications): ?>
               <?php
               $notificationRole = 'admin';
               $notificationCsrfToken = sessionCsrfToken('admin_csrf_token');
               $notificationEndpoint = '../notifications.php?role=admin';
               require dirname(__DIR__) . '/app/views/order_notification_box.php';
               ?>
          <?php endif; ?>

     <section class="admin-insights" aria-labelledby="sales-overview-title">
          <h2 id="sales-overview-title">Sales overview</h2>
          <div class="admin-insight-grid">
               <article class="admin-insight-card"><span>Checkouts placed</span><strong><?php echo number_format((int) $orderMetrics['checkout_count']); ?></strong><small><?php echo number_format((int) $orderMetrics['order_line_count']); ?> product lines · hidden history included</small></article>
               <article class="admin-insight-card"><span>Customers</span><strong><?php echo number_format((int) $customerMetrics['customer_count']); ?></strong><small><?php echo number_format((int) $customerMetrics['ordering_customer_count']); ?> have order history</small></article>
               <article class="admin-insight-card"><span>Active products</span><strong><?php echo number_format((int) $productMetrics['active_product_count']); ?></strong><small><?php echo number_format((int) $productMetrics['product_count']); ?> total in the catalog</small></article>
               <article class="admin-insight-card"><span><?php echo $accountingSchemaAvailable ? 'Recorded COD collected' : 'Payment-confirmed COD'; ?></span><strong>₹<?php echo number_format((float) $orderMetrics['collected_value'], 2); ?></strong><small><?php echo $accountingSchemaAvailable ? 'By collection timestamp · before refunds or fees' : 'Legacy payment status; collection time not recorded'; ?></small></article>
               <?php if ($accountingSchemaAvailable && (float) $orderMetrics['legacy_collected_value'] > 0): ?>
                    <article class="admin-insight-card"><span>Older COD without collection date</span><strong>₹<?php echo number_format((float) $orderMetrics['legacy_collected_value'], 2); ?></strong><small>Payment status is completed; collection time and actor were not captured</small></article>
               <?php endif; ?>
               <article class="admin-insight-card"><span>Awaiting COD collection</span><strong>₹<?php echo number_format((float) $orderMetrics['pending_value'], 2); ?></strong><small><?php echo number_format((int) $orderMetrics['pending_cod_count']); ?> pending COD lines · <a href="view_orders.php">review orders</a></small></article>
               <article class="admin-insight-card"><span><?php echo $accountingSchemaAvailable ? 'COD collected recently' : 'COD on recent orders'; ?></span><strong>₹<?php echo number_format((float) $orderMetrics['recent_value'], 2); ?></strong>
                    <small>
                         <?php if ($growthPercent === null): ?>
                             <?php echo (float) $orderMetrics['recent_value'] > 0 ? ($accountingSchemaAvailable ? 'Collections in the last 30 calendar days; no previous-period baseline' : 'Orders placed in the last 30 calendar days; no previous-period baseline') : ($accountingSchemaAvailable ? 'No recorded collections in the last 30 calendar days' : 'No collections on orders placed in the last 30 calendar days'); ?>
                         <?php else: ?>
                             <?php echo ($growthPercent > 0 ? '+' : '') . number_format($growthPercent, 1); ?>% vs. <?php echo $accountingSchemaAvailable ? 'collections in' : 'orders placed in'; ?> the previous 30 calendar days
                         <?php endif; ?>
                    </small>
               </article>
               <?php if ($inventoryAvailable): ?>
                    <article class="admin-insight-card"><span>Total Catalog Units</span><strong><?php echo number_format($inventorySummary['total_units']); ?></strong><small><?php echo number_format($inventorySummary['active_product_count']); ?> active catalog listings</small></article>
                    <article class="admin-insight-card"><span>Low-Stock Alerts</span><strong style="<?php echo ($inventorySummary['low_stock_count'] > 0 || $inventorySummary['out_of_stock_count'] > 0) ? 'color:#b45309;' : 'color:#15803d;'; ?>"><?php echo number_format($inventorySummary['low_stock_count'] + $inventorySummary['out_of_stock_count']); ?></strong><small><?php echo $inventorySummary['out_of_stock_count'] > 0 ? '<span style="color:#b91c1c; font-weight:700;">' . number_format($inventorySummary['out_of_stock_count']) . ' out of stock · </span>' : ''; ?><?php echo number_format($inventorySummary['low_stock_count']); ?> below threshold</small></article>
               <?php endif; ?>
          </div>
          <div class="admin-insight-panels">
               <section class="admin-insight-panel" aria-labelledby="sales-trend-title">
                    <h3 id="sales-trend-title">Daily COD collected</h3>
                    <p><?php echo $accountingSchemaAvailable ? 'Recorded cash collection by collection date' : 'Payment-confirmed COD value by order date'; ?> · last 7 calendar days.</p>
                    <div class="admin-sales-chart" role="img" aria-label="Daily gross COD collected over the last seven calendar days">
                         <?php foreach ($salesDays as $salesDay): ?>
                              <?php $barHeight = $maximumDailySales > 0 ? max(3, ($salesDay['value'] / $maximumDailySales) * 100) : 3; ?>
                              <div class="admin-sales-day" title="<?php echo htmlspecialchars(date('M j', strtotime($salesDay['date'])) . ': ₹' . number_format($salesDay['value'], 2), ENT_QUOTES, 'UTF-8'); ?>">
                                   <div class="admin-sales-day__bar" style="height: <?php echo number_format($barHeight, 2, '.', ''); ?>%"></div>
                                   <strong>₹<?php echo number_format($salesDay['value'], 0); ?></strong>
                                   <span><?php echo htmlspecialchars(date('D', strtotime($salesDay['date'])), ENT_QUOTES, 'UTF-8'); ?></span>
                              </div>
                         <?php endforeach; ?>
                    </div>
               </section>
               <section class="admin-insight-panel" aria-labelledby="order-progress-title">
                    <h3 id="order-progress-title">Payment status</h3>
                    <p><?php echo number_format((int) $orderMetrics['completed_count']); ?> payment-confirmed of <?php echo number_format($knownPaymentLines); ?> known-status product lines</p>
                    <div class="admin-progress-track" role="progressbar" aria-label="Payment-confirmed share of lines with known payment status" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) round($completionRate); ?>">
                         <span style="width: <?php echo number_format($completionRate, 2, '.', ''); ?>%"></span>
                    </div>
                    <div class="admin-progress-copy"><?php echo number_format($completionRate, 1); ?>% payment-completed · <?php echo number_format((int) $orderMetrics['pending_count']); ?> payment-pending</div>
                    <?php if ((int) $orderMetrics['review_count'] > 0): ?>
                         <p class="admin-data-warning"><?php echo number_format((int) $orderMetrics['review_count']); ?> lines have an unknown payment status and are excluded from the percentage and collected-sales totals.</p>
                    <?php endif; ?>
                    <?php if ((int) $orderMetrics['cancelled_paid_count'] > 0): ?>
                         <p class="admin-data-warning"><?php echo number_format((int) $orderMetrics['cancelled_paid_count']); ?> cancelled lines have completed payment and need refund review.</p>
                    <?php endif; ?>
                    <h4 class="admin-status-heading">Fulfillment by checkout</h4>
                    <ul class="admin-status-list">
                         <?php foreach (['pending' => 'Pending', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'not_recorded' => 'Not recorded', 'inconsistent' => 'Inconsistent · review'] as $statusKey => $statusLabel): ?>
                              <?php if (($fulfillmentCounts[$statusKey] ?? 0) > 0): ?>
                                   <li><span><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span><strong><?php echo number_format($fulfillmentCounts[$statusKey]); ?></strong></li>
                              <?php endif; ?>
                         <?php endforeach; ?>
                    </ul>
                    <a class="button" href="view_orders.php">Manage orders</a>
               </section>
          </div>
          <section class="admin-insight-panel" aria-labelledby="top-products-title" style="margin-top: 16px;">
               <h3 id="top-products-title">Top products by COD collected</h3>
               <p><?php echo $accountingSchemaAvailable ? 'Products with a recorded collection event; older payment-confirmed orders without event dates are excluded.' : 'Payment-confirmed units and gross COD value, grouped by canonical product where mapped.'; ?></p>
               <?php if ($topProducts): ?>
                    <div class="admin-table-wrap">
                         <table class="admin-top-products">
                              <thead><tr><th>Product</th><th>Units in paid orders</th><th>COD collected</th></tr></thead>
                              <tbody>
                                   <?php foreach ($topProducts as $topProduct): ?>
                                        <tr><td><?php echo htmlspecialchars($topProduct['product_name'], ENT_QUOTES, 'UTF-8'); ?></td><td><?php echo number_format((int) $topProduct['units_sold']); ?></td><td>₹<?php echo number_format((float) $topProduct['sales_value'], 2); ?></td></tr>
                                   <?php endforeach; ?>
                              </tbody>
                         </table>
                    </div>
               <?php else: ?>
                    <p>No payment-confirmed COD collections have been recorded yet.</p>
               <?php endif; ?>
          </section>
     <?php if ($inventoryAvailable && count($lowStockProducts) > 0): ?>
          <section class="admin-insight-panel" style="margin-top: 20px; border-left: 4px solid #f59e0b;" aria-labelledby="low-stock-title">
               <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <div>
                         <h3 id="low-stock-title" style="color:#b45309; margin:0 0 4px;"><i class="fa-solid fa-triangle-exclamation"></i> Low Stock &amp; Reorder Alerts</h3>
                         <p style="margin:0; font-size:13px; color:var(--adm-muted);">The following active products are at or below their low-stock safety threshold.</p>
                    </div>
                    <div>
                         <a href="inventory_ledger.php" class="button" style="background:#fef3c7; color:#92400e; border:1px solid #fde68a;"><i class="fa-solid fa-boxes-stacked"></i> View Stock Ledger</a>
                    </div>
               </div>
               <div class="admin-table-wrap" style="margin:16px 0 0;">
                    <table>
                         <thead>
                              <tr>
                                   <th>ID</th>
                                   <th>Product</th>
                                   <th>Current Stock</th>
                                   <th>Threshold</th>
                                   <th>Status</th>
                                   <th>Actions</th>
                              </tr>
                         </thead>
                         <tbody>
                              <?php foreach ($lowStockProducts as $low): ?>
                                   <tr>
                                        <td><strong>#<?php echo (int) $low['id']; ?></strong></td>
                                        <td><strong><?php echo htmlspecialchars($low['name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td>
                                             <strong style="<?php echo $low['stock_quantity'] <= 0 ? 'color:#b91c1c;' : 'color:#b45309;'; ?>">
                                                  <?php echo number_format($low['stock_quantity']); ?> units
                                             </strong>
                                        </td>
                                        <td><?php echo number_format($low['low_stock_threshold']); ?> units</td>
                                        <td>
                                             <?php if ($low['stock_quantity'] <= 0): ?>
                                                  <span class="stock-badge stock-badge--out"><i class="fa-solid fa-circle-xmark"></i> Out of Stock</span>
                                             <?php else: ?>
                                                  <span class="stock-badge stock-badge--low"><i class="fa-solid fa-triangle-exclamation"></i> Low Stock</span>
                                             <?php endif; ?>
                                        </td>
                                        <td>
                                             <div class="admin-table-actions">
                                                  <a href="edit_product.php?id=<?php echo (int) $low['id']; ?>" class="button"><i class="fa-solid fa-pen-to-square"></i> Restock</a>
                                             </div>
                                        </td>
                                   </tr>
                              <?php endforeach; ?>
                         </tbody>
                    </table>
               </div>
          </section>
     <?php endif; ?>

     <div class="admin-section-header">
          <p class="admin-kicker"><i class="fa-solid fa-boxes-stacked"></i> Catalog directory</p>
          <h2>Unified product catalog</h2>
          <p>Active and archived products across Home and Shop collections.</p>
     </div>
     <div class="admin-table-wrap admin-table-wrap--products" role="region" aria-label="Unified product catalog" tabindex="0">
     <table>
          <thead>
          <tr>
               <th>ID</th>
               <th>Display</th>
               <th>Section</th>
               <th>Legacy Mapping</th>
               <th>Product Name</th>
               <th>Image</th>
               <th>Selling Price</th>
               <th>Original Price</th>
               <?php if ($unitCostAvailable): ?><th>Purchase Cost</th><?php endif; ?>
               <?php if ($inventoryAvailable): ?><th>Stock Level</th><?php endif; ?>
               <th>Status</th>
               <th>Actions</th>
          </tr>
          </thead>
          <tbody>
          <?php
          $productsResult = $conn->query(
               "SELECT id, legacy_table, legacy_id, home_section, display_location, name, product_img, price, real_price, " .
                    ($unitCostAvailable ? 'unit_cost, ' : '') .
                    ($inventoryAvailable ? 'stock_quantity, low_stock_threshold, ' : '') .
                    "is_active FROM products ORDER BY home_section, id DESC"
          );
          while ($row = $productsResult->fetch_assoc()) {
               $isActive = (int) $row['is_active'] === 1;
               $stockCell = '';
               if ($inventoryAvailable) {
                    $stockQty = (int) ($row['stock_quantity'] ?? 0);
                    $threshold = (int) ($row['low_stock_threshold'] ?? 10);
                    if ($stockQty <= 0) {
                         $stockCell = "<td><span class='stock-badge stock-badge--out'><i class='fa-solid fa-circle-xmark'></i> 0 units</span></td>";
                    } elseif ($stockQty <= $threshold) {
                         $stockCell = "<td><span class='stock-badge stock-badge--low'><i class='fa-solid fa-triangle-exclamation'></i> " . number_format($stockQty) . " left</span></td>";
                    } else {
                         $stockCell = "<td><span class='stock-badge stock-badge--healthy'><i class='fa-solid fa-circle-check'></i> " . number_format($stockQty) . " in stock</span></td>";
                    }
               }
               echo "<tr>
               <td><strong>#" . (int) $row['id'] . "</strong></td>
               <td>" . htmlspecialchars($row['display_location'], ENT_QUOTES, 'UTF-8') . "</td>
               <td>" . htmlspecialchars($row['home_section'], ENT_QUOTES, 'UTF-8') . "</td>
               <td>" . ($row['legacy_table'] === null ? '<span style=\"color:var(--adm-muted);\">New</span>' : htmlspecialchars($row['legacy_table'], ENT_QUOTES, 'UTF-8') . ":" . (int) $row['legacy_id']) . "</td>
               <td><strong>" . htmlspecialchars($row['name'] ?? '', ENT_QUOTES, 'UTF-8') . "</strong></td>
               <td><img src='../" . htmlspecialchars($row['product_img'], ENT_QUOTES, 'UTF-8') . "' alt='Product Image'></td>
               <td><strong class='admin-price'>₹" . number_format((float) $row['price'], 2) . "</strong></td>
               <td><span class='admin-price-real'>₹" . number_format((float) $row['real_price'], 2) . "</span></td>
               " . ($unitCostAvailable ? "<td>" . ($row['unit_cost'] === null ? '<span style=\"color:var(--adm-muted);\">Not set</span>' : '₹' . number_format((float) $row['unit_cost'], 2)) . "</td>" : '') . "
               " . $stockCell . "
               <td>" . ($isActive ? "<span class='admin-badge admin-badge--active'><i class='fa-solid fa-circle-check'></i> Active</span>" : "<span class='admin-badge admin-badge--archived'><i class='fa-solid fa-box-archive'></i> Archived</span>") . "</td>
               <td>
                    <div class='admin-table-actions'>
                         <a href='edit_product.php?id=" . (int) $row['id'] . "' class='button'><i class='fa-solid fa-pen'></i> Edit</a>
                         <form action='delete_product.php' method='post'>
                              <input type='hidden' name='csrf_token' value='" . $escapedCsrfToken . "'>
                              <input type='hidden' name='id' value='" . (int) $row['id'] . "'>
                              <input type='hidden' name='action' value='" . ($isActive ? 'archive' : 'reactivate') . "'>
                              <button type='submit' class='button " . ($isActive ? 'button--danger' : '') . "'>" . ($isActive ? "<i class='fa-solid fa-box-archive'></i> Archive" : "<i class='fa-solid fa-rotate-left'></i> Reactivate") . "</button>
                         </form>
                         " . (!$isActive ? "
                         <form action='delete_product.php' method='post'>
                              <input type='hidden' name='csrf_token' value='" . $escapedCsrfToken . "'>
                              <input type='hidden' name='id' value='" . (int) $row['id'] . "'>
                              <input type='hidden' name='action' value='delete'>
                              <label style='font-size:11px; display:inline-flex; align-items:center; gap:3px;'><input type='checkbox' name='confirm_delete' value='1' required> Confirm</label>
                              <button type='submit' class='button button--danger' onclick=\"return confirm('Permanently delete this product? This cannot be undone.');\"><i class='fa-solid fa-trash-can'></i> Delete</button>
                         </form>" : '') . "
                    </div>
               </td>
               </tr>";
          }
          ?>
          </tbody>
     </table>
     </div>

     </main>
</body>

</html>