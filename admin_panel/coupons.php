<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers.php';
app_session_start();
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';
require_once dirname(__DIR__) . '/app/coupons.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

adminRequirePermission('manage_coupons', 'dashboard.php');

$adminActor = adminCurrentEmail();
$csrfToken = sessionCsrfToken('admin_csrf_token');
$flashSuccess = '';
$flashError = '';

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        $flashError = 'Session security token expired. Please refresh and try again.';
    } else {
        $formAction = trim((string) ($_POST['form_action'] ?? ''));

        if ($formAction === 'create_coupon') {
            if (rateLimiterIsBlocked($conn, 'admin_create_coupon', $adminActor)) {
                $flashError = 'Rate limit exceeded for creating coupons. Please wait 15 minutes before creating more coupons.';
            } else {
                $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
                $desc = trim((string) ($_POST['description'] ?? ''));
                $type = trim((string) ($_POST['discount_type'] ?? 'percentage'));
                $val = filter_var($_POST['discount_value'] ?? 0, FILTER_VALIDATE_FLOAT);
                $minOrder = filter_var($_POST['min_order_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
                $maxDiscount = !empty($_POST['max_discount_amount']) ? filter_var($_POST['max_discount_amount'], FILTER_VALIDATE_FLOAT) : null;
                $maxUses = filter_var($_POST['max_uses'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $expiresAt = !empty($_POST['expires_at']) ? trim((string) $_POST['expires_at']) . ' 23:59:59' : null;

                if ($code === '' || strlen($code) > 30 || !preg_match('/^[A-Z0-9_-]+$/', $code)) {
                    rateLimiterHit($conn, 'admin_create_coupon', $adminActor);
                    $flashError = 'Please enter a valid alphanumeric coupon code (up to 30 characters).';
                } elseif ($val === false || $val <= 0) {
                    rateLimiterHit($conn, 'admin_create_coupon', $adminActor);
                    $flashError = 'Please enter a positive discount value.';
                } elseif ($type === 'percentage' && $val > 100) {
                    rateLimiterHit($conn, 'admin_create_coupon', $adminActor);
                    $flashError = 'Percentage discount cannot exceed 100%.';
                } else {
                    // Check duplicate
                    $check = $conn->prepare("SELECT id FROM coupons WHERE code = ? LIMIT 1");
                    $check->bind_param("s", $code);
                    $check->execute();
                    if ($check->get_result()->num_rows > 0) {
                        rateLimiterHit($conn, 'admin_create_coupon', $adminActor);
                        $flashError = "A coupon with code '$code' already exists.";
                        $check->close();
                    } else {
                        $check->close();
                        $stmt = $conn->prepare("
                            INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_discount_amount, max_uses, expires_at, is_active, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
                        ");
                        $stmt->bind_param("sssdddis", $code, $desc, $type, $val, $minOrder, $maxDiscount, $maxUses, $expiresAt);
                        if ($stmt->execute()) {
                            $newId = $conn->insert_id;
                            $stmt->close();
                            rateLimiterHit($conn, 'admin_create_coupon', $adminActor);
                            logAdminActivity($conn, $adminActor, 'coupon_created', 'coupons', (int) $newId, "Created promotional coupon '$code' ($type: $val)");
                            $flashSuccess = "Coupon '$code' created successfully!";
                        } else {
                            $flashError = 'Failed to create coupon. Database error.';
                        }
                    }
                }
            }
        } elseif ($formAction === 'toggle_status') {
            $couponId = filter_var($_POST['coupon_id'] ?? 0, FILTER_VALIDATE_INT);
            if ($couponId && $couponId > 0) {
                if (toggleCouponStatus($conn, $couponId)) {
                    logAdminActivity($conn, $adminActor, 'coupon_status_toggled', 'coupons', $couponId, "Toggled active status for coupon #$couponId");
                    $flashSuccess = "Coupon status was successfully updated.";
                } else {
                    $flashError = 'Failed to update coupon status.';
                }
            }
        }
    }
}

$couponsList = getAllCouponsForAdmin($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Promotional Discount Coupons — Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
    <style>
        .coupon-code-pill {
            font-family: Consolas, monospace;
            background: rgba(188, 134, 47, 0.2);
            color: #854d0e;
            border: 1px dashed rgba(188, 134, 47, 0.6);
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: 700;
            font-size: 13px;
        }
    </style>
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
            <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
            <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
            <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>

            <div class="admin-nav-dropdown">
                <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true">
                    <i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px; margin-left:2px;"></i>
                </button>
                <div class="admin-nav-dropdown-menu">
                         <a href="reports.php"><i class="fa-solid fa-chart-line"></i> Sales &amp; Profit</a>
                         <a href="coupons.php" class="is-active"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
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
            <div>
                <span class="admin-kicker"><i class="fa-solid fa-ticket"></i> Marketing &amp; Promotions</span>
                <h1>Promotional Discount Coupons</h1>
                <p>Create and manage discount codes, minimum order requirements, and customer redemption limits.</p>
            </div>
            <div>
                <a href="#new-coupon" class="button"><i class="fa-solid fa-plus"></i> Create New Coupon</a>
            </div>
        </div>

        <?php if ($flashSuccess): ?>
            <p role="status" class="admin-notice"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($flashError): ?>
            <p role="alert" class="error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <!-- ── Current Coupons Table ────────────────────────────────────────── -->
        <section class="admin-insight-panel" style="margin-bottom: 28px;">
            <h3>Active &amp; Scheduled Coupons (<?= count($couponsList) ?>)</h3>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Coupon Code</th>
                        <th>Discount Value</th>
                        <th>Min Order</th>
                        <th>Usage / Limit</th>
                        <th>Expiration</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($couponsList)): ?>
                        <tr><td colspan="7" style="text-align:center; padding:20px; color:var(--adm-muted);">No coupons created yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($couponsList as $cpn): ?>
                            <tr>
                                <td>
                                    <span class="coupon-code-pill"><?= htmlspecialchars($cpn['code'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <small style="display:block; color:var(--adm-muted); margin-top:3px;"><?= htmlspecialchars($cpn['description'], ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td>
                                    <strong>
                                        <?= $cpn['discount_type'] === 'percentage' ? number_format((float) $cpn['discount_value'], 0) . '%' : '₹' . number_format((float) $cpn['discount_value'], 2) ?>
                                    </strong>
                                    <?php if (!empty($cpn['max_discount_amount'])): ?>
                                        <small style="display:block; color:var(--adm-muted);">Capped at ₹<?= number_format((float) $cpn['max_discount_amount'], 2) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>₹<?= number_format((float) $cpn['min_order_amount'], 2) ?></td>
                                <td>
                                    <strong><?= (int) $cpn['used_count'] ?></strong> / <?= (int) $cpn['max_uses'] > 0 ? (int) $cpn['max_uses'] : '∞' ?>
                                </td>
                                <td>
                                    <?= !empty($cpn['expires_at']) ? date('M j, Y', strtotime($cpn['expires_at'])) : 'No expiry' ?>
                                </td>
                                <td>
                                    <?php if ((int) $cpn['is_active'] === 1): ?>
                                        <span style="color:#16803d; font-weight:700;"><i class="fa-solid fa-circle-check"></i> Active</span>
                                    <?php else: ?>
                                        <span style="color:#dc2626; font-weight:700;"><i class="fa-solid fa-circle-pause"></i> Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="form_action" value="toggle_status">
                                        <input type="hidden" name="coupon_id" value="<?= (int) $cpn['id'] ?>">
                                        <button type="submit" class="admin-table-actions" style="cursor:pointer; border:1px solid var(--adm-line);">
                                            <?= (int) $cpn['is_active'] === 1 ? 'Pause' : 'Activate' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <!-- ── Create Coupon Form ───────────────────────────────────────────── -->
        <section class="admin-form" id="new-coupon" style="max-width: 760px;">
            <div>
                <span class="admin-kicker"><i class="fa-solid fa-plus"></i> Promo Campaign</span>
                <h2>Create Promotional Coupon</h2>
                <p>Configure discount rules, threshold conditions, and expiration.</p>
            </div>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="form_action" value="create_coupon">

                <div class="admin-form-row">
                    <label>
                        <span>Coupon Code (e.g. HARVEST20) <strong style="color:#dc2626;">*</strong></span>
                        <input type="text" name="code" required uppercase placeholder="VAARSA10" style="text-transform:uppercase;">
                    </label>

                    <label>
                        <span>Description</span>
                        <input type="text" name="description" placeholder="10% off for festival harvest celebration">
                    </label>
                </div>

                <div class="admin-form-row">
                    <label>
                        <span>Discount Type <strong style="color:#dc2626;">*</strong></span>
                        <select name="discount_type" required>
                            <option value="percentage">Percentage (%)</option>
                            <option value="fixed">Fixed Cash Amount (₹)</option>
                        </select>
                    </label>

                    <label>
                        <span>Discount Value <strong style="color:#dc2626;">*</strong></span>
                        <input type="number" name="discount_value" step="0.01" min="0.01" required placeholder="10 or 50">
                    </label>
                </div>

                <div class="admin-form-row">
                    <label>
                        <span>Minimum Order Subtotal (₹)</span>
                        <input type="number" name="min_order_amount" step="0.01" min="0" value="0.00" placeholder="0.00">
                    </label>

                    <label>
                        <span>Max Discount Cap (₹) <small>(for % discounts)</small></span>
                        <input type="number" name="max_discount_amount" step="0.01" min="0" placeholder="Optional cap, e.g. 150">
                    </label>
                </div>

                <div class="admin-form-row">
                    <label>
                        <span>Max Total Uses <small>(0 = unlimited)</small></span>
                        <input type="number" name="max_uses" min="0" value="0">
                    </label>

                    <label>
                        <span>Expiration Date</span>
                        <input type="date" name="expires_at">
                    </label>
                </div>

                <div style="margin-top: 16px;">
                    <button type="submit" class="button btn-complete">
                        <i class="fa-solid fa-check"></i> Create Promotional Coupon
                    </button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
