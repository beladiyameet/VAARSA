<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers.php';
app_session_start();
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';
require_once dirname(__DIR__) . '/app/returns.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php?return_to=order_returns.php");
    exit();
}

adminRequirePermission('manage_returns', 'dashboard.php');

$adminActor = adminCurrentEmail();
$csrfToken = sessionCsrfToken('admin_csrf_token');
$flashSuccess = '';
$flashError = '';

// Handle Status Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        $flashError = 'Session security token expired. Please refresh and try again.';
    } else {
        $formAction = trim((string) ($_POST['form_action'] ?? ''));

        if ($formAction === 'update_return_status') {
            $returnId = filter_var($_POST['return_id'] ?? 0, FILTER_VALIDATE_INT);
            $newStatus = trim((string) ($_POST['status'] ?? ''));
            $adminNotes = trim((string) ($_POST['admin_notes'] ?? ''));

            if ($returnId === false || $returnId <= 0) {
                $flashError = 'Invalid return request reference.';
            } else {
                try {
                    $updated = updateReturnRequestStatus($conn, (int) $returnId, $newStatus, $adminNotes, $adminActor);
                    if ($updated) {
                        $flashSuccess = "Return request #$returnId status updated to " . strtoupper($newStatus) . '.';
                    } else {
                        $flashError = 'Failed to update return request status.';
                    }
                } catch (Throwable $e) {
                    $flashError = 'Error updating status: ' . $e->getMessage();
                }
            }
        }
    }
}

$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
$returnRequests = getAllReturnRequestsForAdmin($conn, $statusFilter);
$returnsAvailable = returnsSchemaAvailable($conn);

// Calculate status counts
$statusCounts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'completed' => 0, 'total' => 0];
$countRes = $returnsAvailable
    ? $conn->query("SELECT status, COUNT(*) AS cnt FROM order_returns GROUP BY status")
    : false;
if ($countRes instanceof mysqli_result) {
    while ($row = $countRes->fetch_assoc()) {
        $s = strtolower((string) $row['status']);
        $c = (int) $row['cnt'];
        if (isset($statusCounts[$s])) {
            $statusCounts[$s] = $c;
        }
        $statusCounts['total'] += $c;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Returns & Replacements | Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.1">
    <style>
        .returns-container { max-width: 1400px; margin: 30px auto; padding: 0 24px; }
        .returns-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
        .returns-header h1 { font-family: Georgia, serif; color: #162a18; margin: 0 0 6px; font-size: 28px; }
        .returns-header p { color: #52604f; margin: 0; font-size: 14px; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .stat-card { background: #fff; padding: 18px 22px; border-radius: 12px; border: 1px solid #e1e7d9; box-shadow: 0 4px 14px rgba(22,42,24,0.04); }
        .stat-card h4 { margin: 0 0 6px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.1em; color: #78836d; font-family: Arial, sans-serif; }
        .stat-card .stat-val { font-size: 26px; font-weight: 700; color: #162a18; font-family: Georgia, serif; }
        .filter-nav { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
        .filter-nav a { padding: 8px 16px; border-radius: 8px; font-size: 13.5px; font-weight: 600; text-decoration: none; border: 1px solid #dcd7c9; background: #fff; color: #354a2b; transition: all 0.18s; }
        .filter-nav a:hover, .filter-nav a.active { background: #162a18; color: #fff; border-color: #162a18; }
        .table-card { background: #fff; border-radius: 12px; border: 1px solid #e1e7d9; overflow-x: auto; -webkit-overflow-scrolling: touch; box-shadow: 0 4px 20px rgba(22,42,24,0.05); }
        .table-card table { width: 100%; min-width: 800px; border-collapse: collapse; text-align: left; }
        .table-card th { background: #faf9f3; padding: 13px 18px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.08em; color: #52604f; border-bottom: 1px solid #e1e7d9; }
        .table-card td { padding: 14px 18px; border-bottom: 1px solid #f0efe8; font-size: 13.5px; vertical-align: top; color: #222; }
        .table-card tr:last-child td { border-bottom: none; }
        .table-card tr:hover td { background: #fdfdfc; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; }
        .badge-pending { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .badge-approved { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-rejected { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .badge-completed { background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe; }
        .badge-type { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 10.5px; font-weight: 700; border-radius: 4px; padding: 2px 7px; }
        .action-select { padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12.5px; background: #fff; }
        .notes-input { width: 100%; min-width: 140px; padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; margin-top: 4px; box-sizing: border-box; }
        .btn-update { background: #162a18; color: #fff; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; margin-top: 5px; }
        .btn-update:hover { background: #23472e; }
        .alert { padding: 12px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 13.5px; font-weight: 600; }
        .alert-success { background: #edf7ee; border: 1px solid #cce5cf; color: #196f26; }
        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    </style>
</head>
<body class="admin-page">
    <header class="admin-toolbar" role="banner">
        <a class="admin-brand" href="dashboard.php" aria-label="Vaarsa Admin Dashboard"><img src="../img/vaarsa-logo.png?v=2" alt="Vaarsa"><span>ADMIN DESK</span></a>
        <nav aria-label="Admin navigation">
            <a href="dashboard.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
            <a href="view_orders.php"><i class="fa-solid fa-receipt"></i> Orders</a>
            <a href="inventory_ledger.php"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
            <a href="view_users.php"><i class="fa-solid fa-users"></i> Users</a>
            <a href="content_manager.php"><i class="fa-solid fa-pen-to-square"></i> Edit Pages</a>
            <div class="admin-nav-dropdown">
                <button type="button" class="admin-nav-dropdown-trigger" aria-haspopup="true" aria-expanded="false"><i class="fa-solid fa-sliders"></i> Operations <i class="fa-solid fa-chevron-down" style="font-size:10px;margin-left:2px;"></i></button>
                <div class="admin-nav-dropdown-menu">
                    <a href="order_returns.php" aria-current="page"><i class="fa-solid fa-rotate-left"></i> Returns &amp; Replacements</a>
                    <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                    <a href="reviews.php"><i class="fa-solid fa-star"></i> Review Moderation</a>
                    <a href="reports.php"><i class="fa-solid fa-chart-line"></i> Profit Analytics</a>
                    <a href="email_monitor.php"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
                    <a href="view_contact_messages.php"><i class="fa-solid fa-inbox"></i> Inquiries</a>
                    <a href="system_health.php"><i class="fa-solid fa-server"></i> System Health</a>
                    <a href="audit_logs.php"><i class="fa-solid fa-shield-halved"></i> Audit Logs</a>
                </div>
            </div>
            <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
            <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
        </nav>
    </header>

    <main class="admin-content returns-container">
        <div class="returns-header">
            <div>
                <h1>Customer Returns &amp; Replacements</h1>
                <p>Manage customer return requests, inspect claimed defect reasons, approve replacements or refund disbursements.</p>
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if (!$returnsAvailable): ?>
            <div class="alert alert-error"><i class="fa-solid fa-database"></i> The returns table is missing. Import <strong>database/migrations/20261026_phase8_shipping_returns_support_up.sql</strong> before using this page.</div>
        <?php endif; ?>

        <!-- Stats Overview -->
        <div class="stats-grid">
            <div class="stat-card">
                <h4>Total Requests</h4>
                <div class="stat-val"><?= $statusCounts['total'] ?></div>
            </div>
            <div class="stat-card" style="border-left: 4px solid #f59e0b;">
                <h4 style="color: #92400e;">Pending Review</h4>
                <div class="stat-val" style="color: #b45309;"><?= $statusCounts['pending'] ?></div>
            </div>
            <div class="stat-card" style="border-left: 4px solid #10b981;">
                <h4 style="color: #065f46;">Approved</h4>
                <div class="stat-val" style="color: #047857;"><?= $statusCounts['approved'] ?></div>
            </div>
            <div class="stat-card" style="border-left: 4px solid #ef4444;">
                <h4 style="color: #991b1b;">Rejected</h4>
                <div class="stat-val" style="color: #b91c1c;"><?= $statusCounts['rejected'] ?></div>
            </div>
            <div class="stat-card" style="border-left: 4px solid #6366f1;">
                <h4 style="color: #3730a3;">Completed</h4>
                <div class="stat-val" style="color: #4338ca;"><?= $statusCounts['completed'] ?></div>
            </div>
        </div>

        <!-- Filter Navigation -->
        <div class="filter-nav">
            <a href="order_returns.php?status=all" class="<?= $statusFilter === 'all' ? 'active' : '' ?>">All Requests (<?= $statusCounts['total'] ?>)</a>
            <a href="order_returns.php?status=pending" class="<?= $statusFilter === 'pending' ? 'active' : '' ?>">Pending (<?= $statusCounts['pending'] ?>)</a>
            <a href="order_returns.php?status=approved" class="<?= $statusFilter === 'approved' ? 'active' : '' ?>">Approved (<?= $statusCounts['approved'] ?>)</a>
            <a href="order_returns.php?status=rejected" class="<?= $statusFilter === 'rejected' ? 'active' : '' ?>">Rejected (<?= $statusCounts['rejected'] ?>)</a>
            <a href="order_returns.php?status=completed" class="<?= $statusFilter === 'completed' ? 'active' : '' ?>">Completed (<?= $statusCounts['completed'] ?>)</a>
        </div>

        <!-- Table Card -->
        <div class="table-card">
            <?php if (empty($returnRequests)): ?>
                <div style="padding: 40px; text-align: center; color: #78836d;">
                    <i class="fa-solid fa-box-open" style="font-size: 36px; margin-bottom: 12px; opacity: 0.6;"></i>
                    <p style="margin: 0; font-size: 15px; font-weight: 600;">No return or replacement requests found under this filter.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Ref #</th>
                            <th>Order Details</th>
                            <th>Customer</th>
                            <th>Request Type</th>
                            <th>Claimed Reason &amp; Notes</th>
                            <th>Status</th>
                            <th>Date Filed</th>
                            <th>Admin Decision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($returnRequests as $req): ?>
                            <tr>
                                <td><strong>#RET-<?= (int) $req['id'] ?></strong></td>
                                <td>
                                    <strong>Order #<?= (int) $req['order_id'] ?></strong><br>
                                    <small style="color: #555;"><?= htmlspecialchars((string) ($req['items_summary'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars((string) ($req['username'] ?? 'Customer'), ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <small style="color: #666;"><?= htmlspecialchars((string) ($req['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td>
                                    <?php if ($req['request_type'] === 'replacement'): ?>
                                        <span class="badge-type" style="background:#fef3c7;color:#92400e;"><i class="fa-solid fa-arrows-rotate"></i> Replacement</span>
                                    <?php else: ?>
                                        <span class="badge-type" style="background:#e0f2fe;color:#075985;"><i class="fa-solid fa-hand-holding-dollar"></i> Return &amp; Refund</span>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width: 280px;">
                                    <strong><?= htmlspecialchars((string) $req['reason'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php if (!empty($req['customer_notes'])): ?>
                                        <div style="font-size: 12px; color: #555; margin-top: 4px; font-style: italic; background: #faf9f3; padding: 4px 8px; border-radius: 4px;">
                                            &ldquo;<?= htmlspecialchars((string) $req['customer_notes'], ENT_QUOTES, 'UTF-8') ?>&rdquo;
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($req['admin_notes'])): ?>
                                        <div style="font-size: 11.5px; color: #166534; margin-top: 4px;">
                                            <i class="fa-solid fa-user-shield"></i> <strong>Admin note:</strong> <?= htmlspecialchars((string) $req['admin_notes'], ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $s = strtolower((string) $req['status']);
                                    $badgeClass = 'badge-pending';
                                    if ($s === 'approved') $badgeClass = 'badge-approved';
                                    elseif ($s === 'rejected') $badgeClass = 'badge-rejected';
                                    elseif ($s === 'completed') $badgeClass = 'badge-completed';
                                    ?>
                                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars(strtoupper($s), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td style="white-space: nowrap; font-size: 12.5px; color: #666;">
                                    <?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $req['created_at'])), ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td>
                                    <?php if (in_array($s, ['rejected', 'completed'], true)): ?>
                                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars(strtoupper($s), ENT_QUOTES, 'UTF-8') ?></span>
                                        <div style="font-size:11.5px;color:#78836d;margin-top:6px;">Final decision; no further changes allowed.</div>
                                    <?php else: ?>
                                    <form method="POST" action="order_returns.php?status=<?= urlencode($statusFilter) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="form_action" value="update_return_status">
                                        <input type="hidden" name="return_id" value="<?= (int) $req['id'] ?>">
                                        
                                        <select name="status" class="action-select">
                                            <?php if ($s === 'pending'): ?>
                                                <option value="pending" selected>Pending</option>
                                                <option value="approved">Approve Request</option>
                                                <option value="rejected">Reject Request</option>
                                            <?php elseif ($s === 'approved'): ?>
                                                <option value="approved" selected>Approved</option>
                                                <option value="rejected">Reject Request</option>
                                                <option value="completed">Mark Completed</option>
                                            <?php endif; ?>
                                        </select>
                                        
                                        <input type="text" name="admin_notes" class="notes-input" placeholder="Admin note..." value="<?= htmlspecialchars((string) ($req['admin_notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn-update"><i class="fa-solid fa-check"></i> Update</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
