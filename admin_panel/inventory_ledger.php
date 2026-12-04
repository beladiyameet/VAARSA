<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/inventory.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
require_once dirname(__DIR__) . '/app/catalog.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
$successMessage = null;
$errorMessage = null;

// Handle manual restock / stock adjustment form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_stock'])) {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
        $errorMessage = 'Your security session expired. Please refresh and try again.';
    } else {
        $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
        $actionType = trim((string) ($_POST['action_type'] ?? 'add'));
        $qtyInput = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $reason = trim((string) ($_POST['reason'] ?? 'supplier_restock'));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if (!$productId || $productId < 1) {
            $errorMessage = 'Please select a valid product to adjust.';
        } elseif ($qtyInput === false || $qtyInput < 0) {
            $errorMessage = 'Quantity must be a positive whole number.';
        } else {
            $currentStock = inventoryGetProductStock($conn, $productId);
            if ($currentStock === null) {
                $errorMessage = 'Selected product could not be located in the catalog.';
            } else {
                $newStock = $actionType === 'add'
                    ? $currentStock['stock_quantity'] + $qtyInput
                    : $qtyInput;

                $adjusted = inventoryAdjustStockManual(
                    $conn,
                    $productId,
                    $newStock,
                    $adminActor,
                    $reason,
                    $notes ?: "Manual adjustment by {$adminActor} ({$reason})"
                );

                if ($adjusted) {
                    $diff = $newStock - $currentStock['stock_quantity'];
                    $diffSign = $diff > 0 ? "+{$diff}" : "{$diff}";
                    logAdminActivity(
                        $conn,
                        $adminActor,
                        'inventory_adjusted',
                        'product',
                        $productId,
                        "Adjusted stock for '{$currentStock['name']}': {$currentStock['stock_quantity']} -> {$newStock} ({$diffSign} units). Reason: {$reason}"
                    );
                    $successMessage = "Successfully updated stock for '{$currentStock['name']}'. New inventory level: {$newStock} units ({$diffSign}).";
                } else {
                    $errorMessage = 'Failed to update inventory. Please try again.';
                }
            }
        }
    }
}

// Read filter parameters
$filterProductId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT) ?: null;
$filterType = trim((string) ($_GET['type'] ?? 'all'));
if (!in_array($filterType, ['all', 'order_reservation', 'order_cancellation', 'manual_adjustment', 'restock', 'correction'], true)) {
    $filterType = 'all';
}

// Fetch all active products for the dropdown
$productsList = [];
$prodRes = $conn->query("SELECT id, name, stock_quantity, low_stock_threshold, product_img FROM products WHERE is_active = 1 ORDER BY name ASC");
if ($prodRes) {
    $productsList = $prodRes->fetch_all(MYSQLI_ASSOC);
    $prodRes->free();
}

// Fetch metrics & movements
$summary = inventoryGetStockSummary($conn);
$movementStats = inventoryGetMovementStats($conn);
$movements = inventoryGetMovements($conn, $filterProductId, $filterType, 100, 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Movements Ledger — Vaarsa Admin</title>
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
        <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard">
            <img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa">
            <span>ADMIN DESK</span>
        </a>
        <nav aria-label="Admin Navigation">
            <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
            <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
            <a href="inventory_ledger.php" aria-current="page"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
            <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
            <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

            <div class="admin-nav-dropdown">
                <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                    <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                </button>
                <div class="admin-nav-dropdown-menu">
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

    <main class="admin-content" role="main">
        <div class="admin-page-heading">
            <span class="admin-kicker"><i class="fa-solid fa-boxes-stacked"></i> Operational Inventory Control</span>
            <h1>Stock Movements &amp; Restock Ledger</h1>
            <p>Real-time audit log of all stock reservations, cancellations, deliveries, and manual adjustments.</p>
        </div>

        <?php if ($successMessage): ?>
            <p role="status" class="admin-notice"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
            <p role="alert" class="error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <!-- Key Inventory Metrics -->
        <div class="admin-insight-grid" style="margin-bottom: 24px;">
            <div class="admin-insight-card">
                <h3>Total Catalog Units</h3>
                <strong><?= number_format($summary['total_units']) ?></strong>
                <small><?= (int) $summary['active_product_count'] ?> active products tracked</small>
            </div>
            <div class="admin-insight-card">
                <h3>Restocked Units</h3>
                <strong style="color: #1e6b29;">+<?= number_format($movementStats['restock_units']) ?></strong>
                <small>Added via supplier restocks &amp; returns</small>
            </div>
            <div class="admin-insight-card">
                <h3>Reserved / Sold Units</h3>
                <strong style="color: #991b1b;">-<?= number_format($movementStats['reserved_units']) ?></strong>
                <small>Allocated to customer orders</small>
            </div>
            <div class="admin-insight-card">
                <h3>Movements Logged</h3>
                <strong><?= number_format($movementStats['total_movements']) ?></strong>
                <small><?= (int) $summary['low_stock_count'] ?> products currently low in stock</small>
            </div>
        </div>

        <!-- Quick Restock & Manual Adjustment Card -->
        <section class="admin-card" style="background:#ffffff; border:1px solid var(--adm-line); border-radius:var(--adm-radius-lg); padding:24px; margin-bottom:28px; box-shadow:var(--adm-shadow);">
            <div class="admin-section-header" style="margin-bottom: 16px;">
                <h2 style="font-size:18px; color:var(--adm-primary); margin:0 0 4px;"><i class="fa-solid fa-dolly"></i> Quick Restock &amp; Stock Adjustment</h2>
                <p style="margin:0; font-size:13px; color:var(--adm-muted);">Select any catalog product to add received inventory or set an exact reconciled count.</p>
            </div>

            <form method="POST" action="inventory_ledger.php" style="display:flex; flex-wrap:wrap; gap:16px; align-items:flex-end;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div style="flex:1; min-width:240px;">
                    <label for="adj-product" style="display:block; font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-bottom:6px;">Product</label>
                    <select id="adj-product" name="product_id" required style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-family:inherit; background:#ffffff;">
                        <option value="">-- Choose Product --</option>
                        <?php foreach ($productsList as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= $filterProductId === (int) $p['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8') ?> (Current Stock: <?= (int) $p['stock_quantity'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="width:160px;">
                    <label for="adj-action" style="display:block; font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-bottom:6px;">Action</label>
                    <select id="adj-action" name="action_type" required style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-family:inherit; background:#ffffff;">
                        <option value="add">Add Units (+)</option>
                        <option value="set">Set Exact Count</option>
                    </select>
                </div>

                <div style="width:120px;">
                    <label for="adj-qty" style="display:block; font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-bottom:6px;">Quantity</label>
                    <input id="adj-qty" type="number" name="quantity" min="1" max="10000" placeholder="e.g. 50" required style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-family:inherit; box-sizing:border-box;">
                </div>

                <div style="width:180px;">
                    <label for="adj-reason" style="display:block; font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-bottom:6px;">Reason</label>
                    <select id="adj-reason" name="reason" required style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-family:inherit; background:#ffffff;">
                        <option value="supplier_restock">Supplier Restock</option>
                        <option value="inventory_reconciliation">Inventory Recount</option>
                        <option value="customer_return">Customer Return</option>
                        <option value="damaged_goods">Damaged / Expired</option>
                        <option value="correction">Count Correction</option>
                    </select>
                </div>

                <div style="flex:1; min-width:180px;">
                    <label for="adj-notes" style="display:block; font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-bottom:6px;">Notes / Invoice #</label>
                    <input id="adj-notes" type="text" name="notes" placeholder="e.g. Delivery PO #8942" style="width:100%; padding:9px 12px; border:1px solid var(--adm-line); border-radius:6px; font-family:inherit; box-sizing:border-box;">
                </div>

                <div>
                    <button type="submit" name="adjust_stock" class="button" style="padding:10px 20px; font-family:inherit; cursor:pointer;">
                        <i class="fa-solid fa-floppy-disk"></i> Apply Adjustment
                    </button>
                </div>
            </form>
        </section>

        <!-- Filters & Movement Ledger Table -->
        <section style="background:#ffffff; border:1px solid var(--adm-line); border-radius:var(--adm-radius-lg); overflow:hidden; box-shadow:var(--adm-shadow);">
            <div style="padding:16px 20px; background:#fdfbf7; border-bottom:1px solid var(--adm-line); display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
                <form method="GET" action="inventory_ledger.php" style="display:flex; flex-wrap:wrap; align-items:center; gap:12px; margin:0;">
                    <label for="filter-prod" style="font-size:12.5px; font-weight:700; color:var(--adm-ink);">Filter by Product:</label>
                    <select id="filter-prod" name="product_id" onchange="this.form.submit()" style="padding:6px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13px; font-family:inherit; background:#ffffff;">
                        <option value="">All Products</option>
                        <?php foreach ($productsList as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= $filterProductId === (int) $p['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="filter-type" style="font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-left:8px;">Movement Type:</label>
                    <select id="filter-type" name="type" onchange="this.form.submit()" style="padding:6px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13px; font-family:inherit; background:#ffffff;">
                        <option value="all" <?= $filterType === 'all' ? 'selected' : '' ?>>All Movement Types</option>
                        <option value="restock" <?= $filterType === 'restock' ? 'selected' : '' ?>>Restocks (+)</option>
                        <option value="order_reservation" <?= $filterType === 'order_reservation' ? 'selected' : '' ?>>Order Reservations (-)</option>
                        <option value="order_cancellation" <?= $filterType === 'order_cancellation' ? 'selected' : '' ?>>Cancellations / Restores (+)</option>
                        <option value="manual_adjustment" <?= $filterType === 'manual_adjustment' ? 'selected' : '' ?>>Manual Adjustments</option>
                        <option value="correction" <?= $filterType === 'correction' ? 'selected' : '' ?>>Corrections</option>
                    </select>

                    <?php if ($filterProductId || $filterType !== 'all'): ?>
                        <a href="inventory_ledger.php" style="font-size:12.5px; color:#991b1b; text-decoration:none; margin-left:8px;"><i class="fa-solid fa-xmark"></i> Clear Filters</a>
                    <?php endif; ?>
                </form>

                <div style="font-size:13px; color:var(--adm-muted);">
                    Showing <strong><?= count($movements) ?></strong> recorded ledger events
                </div>
            </div>

            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr>
                            <th style="width:60px;">ID</th>
                            <th style="width:160px;">Date &amp; Time</th>
                            <th>Product</th>
                            <th>Movement Type</th>
                            <th style="text-align:right;">Change</th>
                            <th style="text-align:right;">Resulting Stock</th>
                            <th>Reference</th>
                            <th>Actor</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movements)): ?>
                            <tr>
                                <td colspan="9" style="text-align:center; padding:36px; color:var(--adm-muted);">
                                    <i class="fa-solid fa-boxes-packing" style="font-size:32px; color:#d6cebe; margin-bottom:8px; display:block;"></i>
                                    No stock movements recorded matching current filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movements as $m): ?>
                                <?php
                                $isPositive = (int) $m['quantity_change'] > 0;
                                $isNegative = (int) $m['quantity_change'] < 0;
                                $badgeColor = '#3b82f6';
                                $badgeBg = '#eff6ff';
                                if ($m['movement_type'] === 'restock') {
                                    $badgeColor = '#166534';
                                    $badgeBg = '#f0fdf4';
                                } elseif ($m['movement_type'] === 'order_reservation') {
                                    $badgeColor = '#991b1b';
                                    $badgeBg = '#fef2f2';
                                } elseif ($m['movement_type'] === 'order_cancellation') {
                                    $badgeColor = '#92400e';
                                    $badgeBg = '#fefce8';
                                }
                                $isLowStock = (int) $m['resulting_stock'] <= (int) ($m['low_stock_threshold'] ?? 10);
                                ?>
                                <tr>
                                    <td style="color:var(--adm-muted); font-size:12px;">#<?= (int) $m['id'] ?></td>
                                    <td style="white-space:nowrap; font-size:12.5px;"><?= htmlspecialchars($m['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:10px;">
                                            <?php if (!empty($m['product_img'])): ?>
                                                <img src="../<?= htmlspecialchars($m['product_img'], ENT_QUOTES, 'UTF-8') ?>" alt="" style="width:32px; height:32px; border-radius:4px; object-fit:contain; background:#f7f5ed; border:1px solid #e6decb;">
                                            <?php endif; ?>
                                            <strong><?= htmlspecialchars($m['product_name'] ?? ('Product #' . (int) $m['product_id']), ENT_QUOTES, 'UTF-8') ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <span style="display:inline-block; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:700; text-transform:uppercase; color:<?= $badgeColor ?>; background:<?= $badgeBg ?>; border:1px solid <?= $badgeColor ?>33;">
                                            <?= htmlspecialchars(str_replace('_', ' ', $m['movement_type']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td style="text-align:right; font-weight:700; color:<?= $isPositive ? '#166534' : ($isNegative ? '#991b1b' : 'var(--adm-ink)') ?>;">
                                        <?= $isPositive ? '+' : '' ?><?= (int) $m['quantity_change'] ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <strong><?= (int) $m['resulting_stock'] ?></strong>
                                        <?php if ($isLowStock): ?>
                                            <span style="display:inline-block; padding:1px 5px; border-radius:3px; font-size:10px; font-weight:700; color:#991b1b; background:#fee2e2; margin-left:4px;">LOW</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($m['reference_id'])): ?>
                                            <a href="view_orders.php?search=<?= urlencode($m['reference_id']) ?>" style="color:var(--adm-gold-dark); text-decoration:none; font-weight:600;">
                                                #<?= htmlspecialchars($m['reference_id'], ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="color:var(--adm-muted);">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="font-size:12.5px;"><?= htmlspecialchars($m['actor_username'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td style="max-width:240px; font-size:12px; color:var(--adm-muted);">
                                        <?= htmlspecialchars($m['notes'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
