<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/helpers.php';
app_session_start();
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
require_once dirname(__DIR__) . '/app/admin_auth.php';
require_once dirname(__DIR__) . '/app/reviews.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

adminRequirePermission('moderate_reviews', 'dashboard.php');

$adminActor = adminCurrentEmail();
$csrfToken = sessionCsrfToken('admin_csrf_token');
$flashSuccess = '';
$flashError = '';

// Handle Moderation Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isValidSessionCsrfToken($_POST['csrf_token'] ?? null, 'admin_csrf_token')) {
        $flashError = 'Session security token expired. Please refresh and try again.';
    } else {
        $reviewId = filter_var($_POST['review_id'] ?? 0, FILTER_VALIDATE_INT);
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));

        if ($reviewId && in_array($newStatus, ['approved', 'rejected'], true)) {
            if (moderateReviewStatus($conn, $reviewId, $newStatus)) {
                logAdminActivity($conn, $adminActor, 'review_moderated', 'product_reviews', $reviewId, "Review #$reviewId status set to '$newStatus'");
                $flashSuccess = "Review #$reviewId was successfully marked as " . strtoupper($newStatus) . ".";
            } else {
                $flashError = 'Failed to update review status.';
            }
        }
    }
}

$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
$reviews = getAllReviewsForAdmin($conn, $statusFilter, 100);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Reviews &amp; Ratings Moderation — Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
    <style>
        .star-rating-pill {
            color: #d97706;
            font-size: 13px;
            font-weight: 700;
        }
        .review-status-pill {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 700;
        }
        .review-status-pill.approved { background: rgba(22, 128, 61, 0.15); color: #166534; }
        .review-status-pill.pending { background: rgba(202, 138, 4, 0.15); color: #854d0e; }
        .review-status-pill.rejected { background: rgba(220, 38, 38, 0.15); color: #991b1b; }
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
                         <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                         <a href="reviews.php" class="is-active"><i class="fa-solid fa-star"></i> Customer Reviews</a>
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
                <span class="admin-kicker"><i class="fa-solid fa-star"></i> Customer Sentiment</span>
                <h1>Product Reviews &amp; Ratings Moderation</h1>
                <p>Review customer testimonials, star ratings, and manage approval status for storefront display.</p>
            </div>
            <div>
                <a href="coupons.php" class="button"><i class="fa-solid fa-ticket"></i> Manage Coupons</a>
            </div>
        </div>

        <?php if ($flashSuccess): ?>
            <p role="status" class="admin-notice"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($flashError): ?>
            <p role="alert" class="error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <div style="display:flex; gap:8px; margin-bottom:16px;">
            <a href="reviews.php?status=all" class="button" style="<?= $statusFilter === 'all' ? 'background:var(--adm-primary); color:#fff;' : 'background:#fff; color:var(--adm-primary);' ?>">All Reviews (<?= count($reviews) ?>)</a>
            <a href="reviews.php?status=approved" class="button" style="<?= $statusFilter === 'approved' ? 'background:var(--adm-primary); color:#fff;' : 'background:#fff; color:var(--adm-primary);' ?>">Approved</a>
            <a href="reviews.php?status=rejected" class="button" style="<?= $statusFilter === 'rejected' ? 'background:var(--adm-primary); color:#fff;' : 'background:#fff; color:var(--adm-primary);' ?>">Rejected</a>
        </div>

        <section class="admin-insight-panel">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Rating</th>
                        <th>Customer</th>
                        <th>Review Details</th>
                        <th>Status</th>
                        <th>Submitted At</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reviews)): ?>
                        <tr>
                            <td colspan="7" style="text-align:center; padding:24px; color:var(--adm-muted);">
                                No customer reviews found under this filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($reviews as $rev): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($rev['product_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td>
                                    <span class="star-rating-pill">
                                        <?= str_repeat('★', (int) $rev['rating']) . str_repeat('☆', 5 - (int) $rev['rating']) ?>
                                        (<?= (int) $rev['rating'] ?>/5)
                                    </span>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($rev['author_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <small style="display:block; color:var(--adm-muted);"><?= htmlspecialchars($rev['author_email'] ?? '', ENT_QUOTES, 'UTF-8') ?></small>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($rev['headline'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <p style="margin:4px 0 0; font-size:12.5px;"><?= nl2br(htmlspecialchars($rev['review_text'], ENT_QUOTES, 'UTF-8')) ?></p>
                                </td>
                                <td>
                                    <span class="review-status-pill <?= htmlspecialchars($rev['status'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= ucfirst($rev['status']) ?>
                                    </span>
                                </td>
                                <td><?= date('M j, Y g:i A', strtotime($rev['created_at'])) ?></td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="review_id" value="<?= (int) $rev['id'] ?>">
                                        <?php if ($rev['status'] !== 'approved'): ?>
                                            <input type="hidden" name="new_status" value="approved">
                                            <button type="submit" class="admin-table-actions" style="color:#166534; cursor:pointer;">Approve</button>
                                        <?php else: ?>
                                            <input type="hidden" name="new_status" value="rejected">
                                            <button type="submit" class="admin-table-actions" style="color:#991b1b; cursor:pointer;">Reject</button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    </main>
</body>
</html>
