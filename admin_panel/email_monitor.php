<?php
include 'includes/auth.php';
include 'includes/db.php';
require_once dirname(__DIR__) . '/app/store_notifications.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';

$csrfToken = sessionCsrfToken('admin_csrf_token');
$adminActor = is_string($_SESSION['admin_email'] ?? null) ? $_SESSION['admin_email'] : 'admin';
$successMessage = null;
$errorMessage = null;

// Handle manual retry action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['retry_email'])) {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!isValidSessionCsrfToken($submittedToken, 'admin_csrf_token')) {
        $errorMessage = 'Your security session expired. Please refresh and try again.';
    } else {
        $eventKey = trim((string) ($_POST['event_key'] ?? ''));
        if (preg_match('/\A[a-f0-9]{64}\z/', $eventKey) !== 1) {
            $errorMessage = 'Invalid email event key.';
        } else {
            $retried = storeNotificationRetryOrderEmail($conn, $eventKey);
            if ($retried) {
                logAdminActivity(
                    $conn,
                    $adminActor,
                    'email_delivery_retried',
                    'email',
                    null,
                    "Admin manually retried delivery for outbox email event '{$eventKey}'"
                );
                $successMessage = "Email delivery was triggered and successfully sent to the recipient.";
            } else {
                $errorMessage = "Retry attempt executed, but delivery could not be completed immediately. Email has been re-queued for next automatic attempt.";
            }
        }
    }
}

// Read filter parameters
$filterStatus = trim((string) ($_GET['status'] ?? 'all'));
$filterType = trim((string) ($_GET['event_type'] ?? 'all'));
$searchQuery = trim((string) ($_GET['search'] ?? ''));

// Validate status filter
$validStatuses = ['all', 'sent', 'queued', 'failed', 'sending'];
if (!in_array($filterStatus, $validStatuses, true)) {
    $filterStatus = 'all';
}

// Build query
$whereClauses = [];
$params = [];
$paramTypes = '';

if ($filterStatus !== 'all') {
    $whereClauses[] = 'delivery_status = ?';
    $paramTypes .= 's';
    $params[] = $filterStatus;
}

if ($filterType !== 'all' && $filterType !== '') {
    $whereClauses[] = 'event_type = ?';
    $paramTypes .= 's';
    $params[] = $filterType;
}

if ($searchQuery !== '') {
    $whereClauses[] = '(recipient_email LIKE ? OR order_group_id LIKE ? OR subject LIKE ?)';
    $paramTypes .= 'sss';
    $searchLike = '%' . $searchQuery . '%';
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
}

$whereSql = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
$sql = "SELECT event_key, order_group_id, customer_id, recipient_email, event_type,
               subject, body, html_body, delivery_status, attempt_count,
               next_attempt_at, created_at, sent_at
        FROM order_event_email_outbox
        {$whereSql}
        ORDER BY created_at DESC
        LIMIT 100";

if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($paramTypes, ...$params);
    $stmt->execute();
    $outboxRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $res = $conn->query($sql);
    $outboxRows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

$stats = storeNotificationGetOutboxStats($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Delivery &amp; Outbox Monitor — Vaarsa Admin</title>
    <link rel="icon" href="../img/vaarsa-logo.png?v=2" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/app.css?v=20261024.4">
    <link rel="stylesheet" href="../css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css?v=20261026.6">
    <style>
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(22, 42, 24, 0.65);
            backdrop-filter: blur(4px);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-card {
            background: #ffffff;
            width: min(880px, 95vw);
            max-height: 90vh;
            border-radius: 12px;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,0.25);
            border: 1px solid var(--adm-line);
        }

        .modal-header {
            padding: 16px 24px;
            background: #fdfbf7;
            border-bottom: 1px solid var(--adm-line);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-body {
            padding: 20px;
            overflow-y: auto;
            flex: 1;
            background: #f7f5ed;
        }

        .modal-body iframe {
            width: 100%;
            height: 520px;
            border: 1px solid var(--adm-line);
            border-radius: 8px;
            background: #ffffff;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 20px;
            color: var(--adm-muted);
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 4px;
        }

        .modal-close:hover {
            color: #991b1b;
            background: #fee2e2;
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
                         <a href="coupons.php"><i class="fa-solid fa-ticket"></i> Coupons &amp; Discounts</a>
                         <a href="reviews.php"><i class="fa-solid fa-star"></i> Customer Reviews</a>
                         <a href="system_health.php"><i class="fa-solid fa-server"></i> System Health &amp; Backup</a>
                         <a href="admin_users.php"><i class="fa-solid fa-user-shield"></i> Admin Staff &amp; Roles</a>
                         <a href="email_monitor.php" class="is-active"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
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
            <span class="admin-kicker"><i class="fa-solid fa-envelope-circle-check"></i> Outbound Communications Telemetry</span>
            <h1>Customer Email Delivery &amp; Outbox Monitor</h1>
            <p>Track transactional email delivery rates, inspect branded HTML previews, and retry pending or failed notifications.</p>
        </div>

        <?php if ($successMessage): ?>
            <p role="status" class="admin-notice"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
            <p role="alert" class="error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <!-- Key Email Metrics Grid -->
        <div class="admin-insight-grid" style="margin-bottom: 24px;">
            <div class="admin-insight-card">
                <h3>Total Tracked Emails</h3>
                <strong><?= number_format($stats['total']) ?></strong>
                <small>Transactional order &amp; status notifications</small>
            </div>
            <div class="admin-insight-card">
                <h3>Successfully Sent</h3>
                <strong style="color: #166534;"><?= number_format($stats['sent']) ?></strong>
                <small>Delivered via SMTP transport</small>
            </div>
            <div class="admin-insight-card">
                <h3>Queued &amp; Sending</h3>
                <strong style="color: #b45309;"><?= number_format($stats['queued']) ?></strong>
                <small>Awaiting delivery cycle or retry interval</small>
            </div>
            <div class="admin-insight-card">
                <h3>Delivery Failures</h3>
                <strong style="color: #991b1b;"><?= number_format($stats['failed']) ?></strong>
                <small>Exceeded maximum retry attempts (5)</small>
            </div>
        </div>

        <!-- Filter & Search Toolbar -->
        <section style="background:#ffffff; border:1px solid var(--adm-line); border-radius:var(--adm-radius-lg); overflow:hidden; box-shadow:var(--adm-shadow); margin-bottom: 28px;">
            <div style="padding:16px 20px; background:#fdfbf7; border-bottom:1px solid var(--adm-line); display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
                <form method="GET" action="email_monitor.php" style="display:flex; flex-wrap:wrap; align-items:center; gap:12px; margin:0;">
                    <label for="filter-status" style="font-size:12.5px; font-weight:700; color:var(--adm-ink);">Status:</label>
                    <select id="filter-status" name="status" onchange="this.form.submit()" style="padding:6px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13px; font-family:inherit; background:#ffffff;">
                        <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="sent" <?= $filterStatus === 'sent' ? 'selected' : '' ?>>Delivered (Sent)</option>
                        <option value="queued" <?= $filterStatus === 'queued' ? 'selected' : '' ?>>Queued</option>
                        <option value="failed" <?= $filterStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                        <option value="sending" <?= $filterStatus === 'sending' ? 'selected' : '' ?>>Sending</option>
                    </select>

                    <label for="filter-type" style="font-size:12.5px; font-weight:700; color:var(--adm-ink); margin-left:8px;">Event Type:</label>
                    <select id="filter-type" name="event_type" onchange="this.form.submit()" style="padding:6px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13px; font-family:inherit; background:#ffffff;">
                        <option value="all" <?= $filterType === 'all' ? 'selected' : '' ?>>All Notification Events</option>
                        <option value="order_confirmed" <?= $filterType === 'order_confirmed' ? 'selected' : '' ?>>Order Confirmed</option>
                        <option value="shipped" <?= $filterType === 'shipped' ? 'selected' : '' ?>>Order Shipped</option>
                        <option value="delivered" <?= $filterType === 'delivered' ? 'selected' : '' ?>>Order Delivered</option>
                        <option value="cancelled" <?= $filterType === 'cancelled' ? 'selected' : '' ?>>Order Cancelled</option>
                        <option value="payment_completed" <?= $filterType === 'payment_completed' ? 'selected' : '' ?>>COD Payment Completed</option>
                    </select>

                    <input type="text" name="search" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search email, order #..." style="padding:6px 12px; border:1px solid var(--adm-line); border-radius:6px; font-size:13px; font-family:inherit; width:200px;">
                    <button type="submit" class="button" style="padding:6px 14px; font-size:13px; font-family:inherit;"><i class="fa-solid fa-magnifying-glass"></i> Search</button>

                    <?php if ($filterStatus !== 'all' || $filterType !== 'all' || $searchQuery !== ''): ?>
                        <a href="email_monitor.php" style="font-size:12.5px; color:#991b1b; text-decoration:none; margin-left:4px;"><i class="fa-solid fa-xmark"></i> Clear</a>
                    <?php endif; ?>
                </form>

                <div style="font-size:13px; color:var(--adm-muted);">
                    Showing <strong><?= count($outboxRows) ?></strong> email outbox records
                </div>
            </div>

            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr>
                            <th style="width:140px;">Event Key</th>
                            <th style="width:130px;">Event Type</th>
                            <th style="width:90px;">Order #</th>
                            <th>Recipient</th>
                            <th>Subject</th>
                            <th style="width:100px;">Status</th>
                            <th style="width:70px; text-align:center;">Tries</th>
                            <th style="width:150px;">Sent / Created</th>
                            <th style="width:160px; text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($outboxRows)): ?>
                            <tr>
                                <td colspan="9" style="text-align:center; padding:36px; color:var(--adm-muted);">
                                    <i class="fa-solid fa-inbox" style="font-size:32px; color:#d6cebe; margin-bottom:8px; display:block;"></i>
                                    No email outbox records found matching current criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($outboxRows as $row): ?>
                                <?php
                                $shortKey = substr($row['event_key'], 0, 10) . '...';
                                $status = (string) $row['delivery_status'];
                                $badgeColor = '#b45309';
                                $badgeBg = '#fefce8';
                                if ($status === 'sent') {
                                    $badgeColor = '#166534';
                                    $badgeBg = '#f0fdf4';
                                } elseif ($status === 'failed') {
                                    $badgeColor = '#991b1b';
                                    $badgeBg = '#fef2f2';
                                } elseif ($status === 'sending') {
                                    $badgeColor = '#1d4ed8';
                                    $badgeBg = '#eff6ff';
                                }

                                $eventLabel = ucwords(str_replace('_', ' ', $row['event_type']));
                                $hasHtml = !empty($row['html_body']);
                                $previewId = 'preview-' . substr($row['event_key'], 0, 12);
                                ?>
                                <tr>
                                    <td style="font-family:monospace; font-size:12px; color:var(--adm-muted);" title="<?= htmlspecialchars($row['event_key'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($shortKey, ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <span style="display:inline-block; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:700; color:var(--adm-primary); background:#edf0e4; border:1px solid #d6decb;">
                                            <?= htmlspecialchars($eventLabel, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="view_orders.php?search=<?= urlencode((string) $row['order_group_id']) ?>" style="font-weight:700; color:var(--adm-gold-dark); text-decoration:none;">
                                            #<?= (int) $row['order_group_id'] ?>
                                        </a>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['recipient_email'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    </td>
                                    <td style="max-width:260px; font-size:13px;">
                                        <?= htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <span style="display:inline-block; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:700; text-transform:uppercase; color:<?= $badgeColor ?>; background:<?= $badgeBg ?>; border:1px solid <?= $badgeColor ?>33;">
                                            <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td style="text-align:center; font-weight:700; color:<?= (int) $row['attempt_count'] > 1 ? '#b45309' : 'inherit' ?>;">
                                        <?= (int) $row['attempt_count'] ?>
                                    </td>
                                    <td style="font-size:12px; color:var(--adm-muted); white-space:nowrap;">
                                        <?php if ($status === 'sent' && !empty($row['sent_at'])): ?>
                                            Sent: <?= htmlspecialchars($row['sent_at'], ENT_QUOTES, 'UTF-8') ?>
                                        <?php else: ?>
                                            Queued: <?= htmlspecialchars($row['created_at'], ENT_QUOTES, 'UTF-8') ?>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <div style="display:inline-flex; gap:6px;">
                                            <?php if ($hasHtml): ?>
                                                <button type="button" onclick="openPreview('<?= $previewId ?>')" class="button" style="padding:4px 8px; font-size:11.5px; background:#f7f5ed; color:var(--adm-primary); border:1px solid var(--adm-line);" title="Preview HTML Email">
                                                    <i class="fa-solid fa-eye"></i> View
                                                </button>
                                                <!-- Hidden Raw HTML container for modal -->
                                                <template id="<?= $previewId ?>">
                                                    <?= $row['html_body'] ?>
                                                </template>
                                            <?php endif; ?>

                                            <?php if ($status !== 'sent'): ?>
                                                <form method="POST" action="email_monitor.php" style="display:inline; margin:0;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="event_key" value="<?= htmlspecialchars($row['event_key'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" name="retry_email" class="button" style="padding:4px 8px; font-size:11.5px; background:#fef2f2; color:#991b1b; border:1px solid #fecaca;" title="Retry Delivery Now">
                                                        <i class="fa-solid fa-rotate-right"></i> Retry
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- Email HTML Preview Modal -->
    <div id="emailPreviewModal" class="modal-overlay" onclick="closePreviewOnBackdrop(event)">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 style="margin:0; font-size:16px; color:var(--adm-primary);"><i class="fa-solid fa-envelope-open"></i> Branded Email Preview</h3>
                    <small style="color:var(--adm-muted);">Live HTML rendering as received by customer email clients.</small>
                </div>
                <button type="button" class="modal-close" onclick="closePreview()" aria-label="Close Preview">&times;</button>
            </div>
            <div class="modal-body">
                <iframe id="previewIframe" title="Email HTML Preview"></iframe>
            </div>
        </div>
    </div>

    <script>
        function openPreview(templateId) {
            const template = document.getElementById(templateId);
            if (!template) return;
            const iframe = document.getElementById('previewIframe');
            iframe.srcdoc = template.innerHTML;
            document.getElementById('emailPreviewModal').style.display = 'flex';
        }

        function closePreview() {
            document.getElementById('emailPreviewModal').style.display = 'none';
            document.getElementById('previewIframe').srcdoc = '';
        }

        function closePreviewOnBackdrop(e) {
            if (e.target.id === 'emailPreviewModal') {
                closePreview();
            }
        }
    </script>
</body>
</html>
