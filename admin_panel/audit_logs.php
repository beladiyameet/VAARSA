<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once dirname(__DIR__) . '/app/admin_reporting.php';
require_once dirname(__DIR__) . '/app/admin_audit.php';
require_once dirname(__DIR__) . '/app/inventory.php';

$accountingSchemaAvailable = adminReportingSchemaAvailable($conn);
$auditAvailable = adminAuditSchemaAvailable($conn);

$filterAction = isset($_GET['action']) && is_string($_GET['action']) ? trim($_GET['action']) : '';
$limit = 100;

$logs = [];
$distinctActions = [];
if ($auditAvailable) {
    $distinctActions = adminAuditGetActions($conn);
    $logs = adminAuditGetRecentLogs($conn, $limit, $filterAction !== '' ? $filterAction : null);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
     <meta charset="UTF-8">
     <meta name="viewport" content="width=device-width, initial-scale=1">
     <title>Audit Logs | Vaarsa Admin</title>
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
                         <a href="email_monitor.php"><i class="fa-solid fa-envelope-open-text"></i> Email Monitor</a>
                         <a href="catalog_links.php"><i class="fa-solid fa-tags"></i> Shop Links</a>
                         <a href="view_contact_messages.php"><i class="fa-solid fa-envelope"></i> Inquiries</a>
                         <a href="audit_logs.php" class="is-active"><i class="fa-solid fa-clock-rotate-left"></i> Audit Logs</a>
                    </div>
               </div>

               <a href="../Home.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Store</a>
               <a href="logout.php" class="admin-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Sign out</a>
          </nav>
     </header>

     <main class="admin-content">
          <div class="admin-page-heading">
               <div>
                    <p class="admin-kicker"><i class="fa-solid fa-shield-halved"></i> Security &amp; Compliance</p>
                    <h1>Administrative Audit Logs</h1>
                    <p>Tamper-evident activity tracking for catalog changes, fulfillment status updates, and user account actions.</p>
               </div>
               <div>
                    <a href="dashboard.php" class="button"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
               </div>
          </div>

          <div class="admin-report-forms">
               <form method="get" action="audit_logs.php">
                    <label for="action-filter" style="font-weight: 600; font-size: 13px; color: var(--adm-muted);">Filter by action:</label>
                    <select id="action-filter" name="action">
                         <option value="">All Administrative Actions</option>
                         <?php foreach ($distinctActions as $act): ?>
                              <option value="<?= htmlspecialchars($act, ENT_QUOTES, 'UTF-8') ?>" <?= $filterAction === $act ? 'selected' : '' ?>>
                                   <?= htmlspecialchars(ucwords(str_replace('_', ' ', $act)), ENT_QUOTES, 'UTF-8') ?>
                              </option>
                         <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button"><i class="fa-solid fa-filter"></i> Apply Filter</button>
                    <?php if ($filterAction !== ''): ?>
                         <a href="audit_logs.php" class="button button--secondary" style="background:#f1f5f9; color:#334155 !important; border:1px solid #cbd5e1;"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    <?php endif; ?>
               </form>
          </div>

          <div class="admin-table-wrap" role="region" aria-label="Audit logs ledger" tabindex="0">
               <table>
                    <thead>
                         <tr>
                              <th>Log ID</th>
                              <th>Timestamp</th>
                              <th>Admin User</th>
                              <th>Action</th>
                              <th>Entity</th>
                              <th>Activity Details</th>
                              <th>Client IP</th>
                         </tr>
                    </thead>
                    <tbody>
                         <?php if (empty($logs)): ?>
                              <tr>
                                   <td colspan="7" style="text-align:center; padding: 32px; color: var(--adm-muted);">
                                        <i class="fa-solid fa-clipboard-check" style="font-size: 24px; margin-bottom: 8px; display:block;"></i>
                                        No audit entries found matching the selection.
                                   </td>
                              </tr>
                         <?php else: ?>
                              <?php foreach ($logs as $log): ?>
                                   <?php
                                   $actionClass = 'admin-badge--active';
                                   if (str_contains($log['action'], 'delete') || str_contains($log['action'], 'archive')) {
                                       $actionClass = 'admin-badge--archived';
                                   } elseif (str_contains($log['action'], 'create') || str_contains($log['action'], 'confirmed')) {
                                       $actionClass = 'stock-badge--healthy';
                                   } else {
                                       $actionClass = 'stock-badge--low';
                                   }
                                   ?>
                                   <tr>
                                        <td><strong>#<?= (int) $log['id'] ?></strong></td>
                                        <td style="white-space: nowrap; font-size: 12.5px; color: var(--adm-muted);">
                                             <i class="fa-regular fa-clock"></i> <?= htmlspecialchars(date('M j, Y H:i:s', strtotime($log['created_at'])), ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td><strong><?= htmlspecialchars($log['admin_username'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td>
                                             <span class="stock-badge <?= $actionClass ?>">
                                                  <?= htmlspecialchars(ucwords(str_replace('_', ' ', $log['action'])), ENT_QUOTES, 'UTF-8') ?>
                                             </span>
                                        </td>
                                        <td>
                                             <span style="font-weight:600; text-transform:capitalize;"><?= htmlspecialchars($log['entity_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                             <?php if ($log['entity_id'] !== null): ?>
                                                  <small style="color:var(--adm-muted);">#<?= (int) $log['entity_id'] ?></small>
                                             <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($log['details'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td style="font-family: monospace; font-size: 12px; color: var(--adm-muted);">
                                             <?= htmlspecialchars($log['ip_address'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                   </tr>
                              <?php endforeach; ?>
                         <?php endif; ?>
                    </tbody>
               </table>
          </div>
     </main>
</body>

</html>
